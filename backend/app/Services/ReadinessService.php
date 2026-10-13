<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\MlPrediction;
use App\Models\SuccessionPosition;
use App\Models\WorkforceRecord;
use App\Services\Ml\FeatureBuilder;
use App\Services\Ml\MlDriver;
use App\Services\Ml\MlPredictor;
use Illuminate\Support\Facades\Log;

/**
 * Panel item 11: a successor candidate's readiness basis — a 0–100 score with
 * a transparent breakdown stored on successor_pools.basis so the Admin sees
 * exactly which figures produced the suggested level.
 *
 * Weights: competency fit 40, performance 25, workforce reliability 20,
 * tenure/experience 15.
 *
 * Missing workforce data does NOT re-normalize the scale: the 20% contributes
 * 0 to the score, `partial` is flagged true and `coverage` reports the weight
 * actually scored (80). Chosen over re-normalizing so a candidate is never
 * rewarded for having no HR2 data — the score and the data gap stay visible.
 */
class ReadinessService
{
    /** Weights must sum to 100. */
    private const W_FIT = 40;
    private const W_PERFORMANCE = 25;
    private const W_WORKFORCE = 20;
    private const W_TENURE = 15;

    public function __construct(
        private PositionFitService $fit,
        private AiEngineService $ai,
    ) {}

    /**
     * @return array{
     *     score: int, level: string, partial: bool, coverage: int,
     *     components: array{competency_fit: array, performance: array, workforce: array, tenure: array},
     *     calculated_at: string
     * }
     */
    public function calculate(Employee $employee, JobPosition $position, ?SuccessionPosition $successionPosition = null): array
    {
        $fit = $this->fit->score($employee, $position);
        $performance = $this->performanceComponent($employee, $successionPosition);
        $workforce = $this->workforceComponent($employee);
        $tenure = $this->tenureComponent($employee, $position);

        $score = (int) round(
            (($fit['fit_percent'] ?? 0) * self::W_FIT
            + $performance['score'] * self::W_PERFORMANCE
            + ($workforce['score'] ?? 0) * self::W_WORKFORCE
            + $tenure['score'] * self::W_TENURE) / 100
        );

        $ruleLevel = $score >= 80 ? 'ready' : ($score >= 60 ? 'high_potential' : 'not_ready');
        $ml = $this->mlReadiness($employee);

        $basis = [
            'score' => min($score, 100),
            'level' => $ml['level'] ?? $ruleLevel,
            'partial' => $workforce['score'] === null || $fit['fit_percent'] === null,
            'coverage' => 100
                - ($workforce['score'] === null ? self::W_WORKFORCE : 0)
                // An all-manual-check position scores no fit — same data-gap rule as HR2.
                - ($fit['fit_percent'] === null ? self::W_FIT : 0),
            'components' => [
                'competency_fit' => [
                    'weight' => self::W_FIT,
                    'score' => $fit['fit_percent'],
                    'detail' => $this->fitDetail($fit),
                ],
                'performance' => $performance + ['weight' => self::W_PERFORMANCE],
                'workforce' => $workforce + ['weight' => self::W_WORKFORCE],
                'tenure' => $tenure + ['weight' => self::W_TENURE],
            ],
            'calculated_at' => now()->toIso8601String(),
        ];

        // When the m1 model answered, keep the rule suggestion alongside so the
        // Admin can compare the two before deciding.
        if ($ml !== null) {
            $basis['rule_level'] = $ruleLevel;
            $basis['ml'] = $ml;
        }

        return $basis;
    }

    /**
     * Phase 6 m1: when the ml driver is active and the readiness model is
     * committed, its prediction becomes the suggested level (the thresholds
     * remain visible as rule_level). Every suggestion is logged to
     * ml_predictions so the AI Models page can show whether admins follow it.
     * Any failure falls back to the rules — ML never breaks readiness.
     */
    private function mlReadiness(Employee $employee): ?array
    {
        if (! MlDriver::usesMl('m1')) {
            return null;
        }

        try {
            $features = app(FeatureBuilder::class)->forEmployee($employee, now());
            $prediction = MlPredictor::predict('m1', $features);

            MlPrediction::create([
                'employee_id' => $employee->id,
                'model' => 'm1',
                'model_version' => $prediction['model_version'],
                'predicted_label' => $prediction['label'],
                'probabilities' => $prediction['probabilities'],
                'top_features' => $prediction['top_features'],
            ]);

            return [
                'level' => $prediction['label'],
                'probabilities' => $prediction['probabilities'],
                'model_version' => $prediction['model_version'],
                'accuracy' => $prediction['accuracy'],
                'top_features' => $prediction['top_features'],
            ];
        } catch (\Throwable $e) {
            Log::warning('m1 readiness prediction failed — keeping the rule level.', [
                'employee_id' => $employee->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 25% — goal + KPI performance from AiEngineService::successorMatch, whose
     * performance component is weighted goal progress (60%) blended with KPI
     * attainment vs target (40%); it falls back to 50 when there is no data.
     */
    private function performanceComponent(Employee $employee, ?SuccessionPosition $successionPosition): array
    {
        $match = $this->ai->successorMatch($employee, $successionPosition?->id ?? 0);
        $score = (float) ($match['components']['performance'] ?? 50.0);

        return [
            'score' => round($score, 1),
            'detail' => 'AiEngineService: 60% weighted goal progress + 40% KPI attainment (50 when unassessed).',
            'source' => 'goals+kpi',
        ];
    }

    /**
     * 20% — reliability over the last 12 months of workforce_records (all
     * sources): attendance rate 60%, tardiness 25%, unexcused absences 15%.
     *
     * Tardiness = lates per scheduled day over the window. Thresholds:
     * ≤0.05 (one late per 20 days) → 100, ≤0.10 → 80, ≤0.20 → 50, else 20.
     * Unexcused absences over the window: 0 → 100, 1–2 → 50, more → 0.
     */
    private function workforceComponent(Employee $employee): array
    {
        $rows = WorkforceRecord::where('employee_id', $employee->id)
            ->whereDate('period_start', '>=', now()->subMonths(12)->toDateString())
            ->get();

        if ($rows->isEmpty()) {
            return [
                'score' => null,
                'detail' => 'No HR2 data for the last 12 months.',
                'source' => null,
                'period_used' => null,
                'attendance_rate' => null,
                'late_count' => null,
                'unexcused' => null,
            ];
        }

        $scheduled = (int) $rows->sum('scheduled_days');
        $attendance = round((float) $rows->avg(fn ($row) => (float) ($row->attendance_rate ?? 0)), 1);
        $lates = (int) $rows->sum('late_count');
        $unexcused = (int) $rows->sum('unexcused_absences');

        $latesPerDay = $scheduled > 0 ? $lates / $scheduled : 0;
        $tardiness = $latesPerDay <= 0.05 ? 100 : ($latesPerDay <= 0.10 ? 80 : ($latesPerDay <= 0.20 ? 50 : 20));
        $unexcusedScore = $unexcused === 0 ? 100 : ($unexcused <= 2 ? 50 : 0);

        $score = round($attendance * 0.60 + $tardiness * 0.25 + $unexcusedScore * 0.15, 1);
        $period = $rows->min('period_start')->toDateString().' to '.$rows->max('period_end')->toDateString();

        return [
            'score' => $score,
            'detail' => "Attendance {$attendance}% over {$period}; {$lates} lates / {$scheduled} scheduled days; {$unexcused} unexcused absences.",
            'source' => $rows->pluck('source')->unique()->sort()->implode(','),
            'period_used' => $period,
            'attendance_rate' => $attendance,
            'late_count' => $lates,
            'unexcused' => $unexcused,
        ];
    }

    /**
     * 15% — tenure vs the position's experience_years_required: at or above →
     * 100, at least half → 60, below → 30. No requirement counts as met.
     */
    private function tenureComponent(Employee $employee, JobPosition $position): array
    {
        $years = $employee->hire_date ? (int) $employee->hire_date->diffInYears(now()) : 0;
        $required = (int) ($position->experience_years_required ?? 0);

        if ($required <= 0) {
            return ['score' => 100, 'detail' => "No experience requirement ({$years} yrs tenure).", 'years' => $years];
        }

        $score = $years >= $required ? 100 : ($years >= $required / 2 ? 60 : 30);

        return ['score' => $score, 'detail' => "{$years} of {$required} required years.", 'years' => $years];
    }

    private function fitDetail(array $fit): string
    {
        $detail = ($fit['fit_percent'] === null ? 'Fit not scored' : "Fit {$fit['fit_percent']}%")
            ." — {$fit['required_met']}/{$fit['required_total']} required met";

        return $fit['manual_checks'] > 0 ? $detail.", {$fit['manual_checks']} need manual review." : $detail.'.';
    }
}
