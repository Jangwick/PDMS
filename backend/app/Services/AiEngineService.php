<?php

namespace App\Services;

use App\Models\AiScore;
use App\Models\Employee;
use App\Models\MlPrediction;
use App\Models\Recommendation;
use App\Services\Ml\FeatureBuilder;
use App\Services\Ml\MlDriver;
use App\Services\Ml\MlPredictor;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AiEngineService
{
    public function analyze(Employee $employee): array
    {
        $performanceScore = $this->calculatePerformanceScore($employee);
        $competencyScore = $this->calculateCompetencyScore($employee);
        $engagementScore = $this->calculateEngagementScore($employee);

        $skillGaps = $this->identifySkillGaps($employee);
        $strengths = $this->identifyStrengths($employee);
        $recommendations = $this->generateRecommendations($employee, $performanceScore, $competencyScore, $skillGaps, $strengths);

        $this->storeAiScore($employee, 'performance', $performanceScore, ['goals', 'kpi_measurements']);
        $this->storeAiScore($employee, 'competency', $competencyScore, ['employee_competencies']);
        $this->storeAiScore($employee, 'engagement', $engagementScore, ['recognitions', 'training', 'goal_progress']);

        $driver = MlDriver::driver();
        $ml = $driver === 'ml' ? $this->mlBand($employee) : null;

        // A likely needs_attention cycle outranks the list's natural order —
        // surface the actionable items (training/course) first. PHP 8 sorts are
        // stable, so everything else keeps its relative order.
        if ($ml !== null && $ml['attention_risk']) {
            usort($recommendations, fn ($a, $b) => (in_array($b->type, ['training', 'course'], true) ? 1 : 0)
                <=> (in_array($a->type, ['training', 'course'], true) ? 1 : 0));
        }

        return [
            'employee_id' => $employee->id,
            'driver' => $driver,
            'scores' => [
                'performance' => round($performanceScore, 2),
                'competency' => round($competencyScore, 2),
                'engagement' => round($engagementScore, 2),
            ],
            'trend' => $this->trendDirection($employee, $performanceScore),
            'strengths' => $strengths,
            'skill_gaps' => $skillGaps,
            'recommendations' => $recommendations,
            ...($ml !== null ? ['ml' => $ml] : []),
        ];
    }

    /**
     * Phase 6 m2: predict the employee's next performance band. The suggestion
     * is logged to ml_predictions and returned with its version + held-out
     * accuracy; it flags development attention, it never stores a decision.
     * Any failure degrades silently to the rules-only analysis.
     */
    protected function mlBand(Employee $employee): ?array
    {
        if (! MlDriver::usesMl('m2')) {
            return null;
        }

        try {
            $features = app(FeatureBuilder::class)->forEmployee($employee, now());
            $prediction = MlPredictor::predict('m2', $features);

            MlPrediction::create([
                'employee_id' => $employee->id,
                'model' => 'm2',
                'model_version' => $prediction['model_version'],
                'predicted_label' => $prediction['label'],
                'probabilities' => $prediction['probabilities'],
                'top_features' => $prediction['top_features'],
            ]);

            return [
                'band' => $prediction['label'],
                'probabilities' => $prediction['probabilities'],
                'model_version' => $prediction['model_version'],
                'accuracy' => $prediction['accuracy'],
                'attention_risk' => $prediction['label'] === 'needs_attention',
            ];
        } catch (\Throwable $e) {
            Log::warning('m2 band prediction failed — analysis continues without it.', [
                'employee_id' => $employee->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function calculatePerformanceScore(Employee $employee): float
    {
        $goals = $employee->goals;
        if ($goals->isEmpty()) {
            return 50.0;
        }

        $totalWeight = $goals->sum('weight') ?: 1;
        $weightedProgress = $goals->sum(function ($goal) {
            $latestUpdate = $goal->updates->sortByDesc('created_at')->first();
            $progress = $latestUpdate ? $latestUpdate->progress_percent : 0;

            return $progress * $goal->weight;
        });

        $kpiScore = $this->kpiScore($employee);

        $goalScore = $weightedProgress / $totalWeight;

        return ($goalScore * 0.6) + ($kpiScore * 0.4);
    }

    protected function kpiScore(Employee $employee): float
    {
        $measurements = $employee->kpiMeasurements;
        if ($measurements->isEmpty()) {
            return 50.0;
        }

        $score = $measurements->avg(function ($measurement) {
            if (! $measurement->kpi || $measurement->kpi->target_value == 0) {
                return 0;
            }

            $ratio = $measurement->measured_value / $measurement->kpi->target_value;

            return min($ratio * 100, 100);
        });

        return $score ?? 50.0;
    }

    protected function calculateCompetencyScore(Employee $employee): float
    {
        $competencies = $employee->competencies;
        if ($competencies->isEmpty()) {
            return 50.0;
        }

        $avg = $competencies->avg('proficiency_level');

        return min(max($avg * 20, 0), 100);
    }

    protected function calculateEngagementScore(Employee $employee): float
    {
        $recognitionPoints = $employee->points->sum('points');
        $trainingCount = $employee->attendance->unique('training_session_id')->count();
        $goalCount = $employee->goals->count();

        $base = 50.0;
        $base += min($recognitionPoints / 10, 20);
        $base += min($trainingCount * 3, 15);
        $base += min($goalCount * 2, 15);

        return min($base, 100);
    }

    protected function identifySkillGaps(Employee $employee): array
    {
        $gaps = $employee->competencies
            ->filter(function ($ec) {
                return $ec->proficiency_level < 3;
            })
            ->map(function ($ec) {
                return [
                    'competency' => $ec->competency->name,
                    'current_level' => $ec->proficiency_level,
                    'target_level' => 4,
                    'gap' => 4 - $ec->proficiency_level,
                ];
            })
            ->values()
            ->toArray();

        return $gaps;
    }

    protected function identifyStrengths(Employee $employee): array
    {
        return $employee->competencies
            ->filter(function ($ec) {
                return $ec->proficiency_level >= 4;
            })
            ->map(function ($ec) {
                return [
                    'competency' => $ec->competency->name,
                    'level' => $ec->proficiency_level,
                    'reason' => 'Proficiency level is '.$ec->proficiency_level.' out of 5.',
                ];
            })
            ->values()
            ->toArray();
    }

    protected function generateRecommendations(Employee $employee, float $performanceScore, float $competencyScore, array $gaps, array $strengths): array
    {
        $recommendations = [];

        foreach ($gaps as $gap) {
            $recommendations[] = $this->createRecommendation($employee, 'training', 'Upskill: '.$gap['competency'], 'Consider targeted training to improve '.$gap['competency'].' proficiency.', 0.85, ['skill_gap' => $gap['competency']]);
        }

        if ($performanceScore < 60) {
            $recommendations[] = $this->createRecommendation($employee, 'goal', 'Create performance improvement goals', 'Performance score is below target. Define SMART goals with manager.', 0.8, ['performance_score' => $performanceScore]);
        }

        if ($competencyScore > 80 && $strengths) {
            $recommendations[] = $this->createRecommendation($employee, 'successor', 'Consider for succession pool', 'Strong competency profile suggests readiness for expanded responsibilities.', 0.7, ['competency_score' => $competencyScore]);
            $recommendations[] = $this->createRecommendation($employee, 'career', 'Career development discussion', 'Schedule a career planning conversation to align strengths with growth opportunities.', 0.75, ['strengths' => $strengths]);
        }

        return $recommendations;
    }

    protected function createRecommendation(Employee $employee, string $type, string $title, string $description, float $confidence, array $reason): Recommendation
    {
        return Recommendation::firstOrCreate(
            [
                'employee_id' => $employee->id,
                'type' => $type,
                'title' => $title,
            ],
            [
                'description' => $description,
                'confidence' => $confidence,
                'reason' => json_encode($reason),
            ]
        );
    }

    protected function storeAiScore(Employee $employee, string $metricType, float $score, array $factors): void
    {
        AiScore::create([
            'employee_id' => $employee->id,
            'metric_type' => $metricType,
            'score' => $score,
            'factors' => $factors,
            'calculated_at' => Carbon::now(),
        ]);
    }

    protected function trendDirection(Employee $employee, float $currentScore): string
    {
        $previousScore = $employee->aiScores()
            ->where('metric_type', 'performance')
            ->orderByDesc('calculated_at')
            ->skip(1)
            ->value('score');

        if ($previousScore === null) {
            return 'stable';
        }

        $diff = $currentScore - $previousScore;

        return $diff > 5 ? 'improving' : ($diff < -5 ? 'declining' : 'stable');
    }

    public function successorMatch(Employee $employee, int $successionPositionId): array
    {
        $employee->load(['competencies.competency', 'goals', 'kpiMeasurements.kpi', 'careerPlans', 'recognitions']);

        $competencyScore = $this->calculateCompetencyScore($employee);
        $performanceScore = $this->calculatePerformanceScore($employee);
        $engagementScore = $this->calculateEngagementScore($employee);

        $matchScore = ($competencyScore * 0.4) + ($performanceScore * 0.35) + ($engagementScore * 0.25);

        return [
            'employee_id' => $employee->id,
            'succession_position_id' => $successionPositionId,
            'match_score' => round($matchScore, 2),
            'components' => [
                'competency' => round($competencyScore, 2),
                'performance' => round($performanceScore, 2),
                'engagement' => round($engagementScore, 2),
            ],
            'confidence' => 0.8,
            'explanation' => 'Weighted blend of competency, performance, and engagement scores.',
        ];
    }
}
