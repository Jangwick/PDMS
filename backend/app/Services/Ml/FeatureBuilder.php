<?php

namespace App\Services\Ml;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Goal;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\Recognition;
use App\Models\SuccessorPool;
use App\Models\WorkforceRecord;
use App\Services\PositionFitService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Phase 6: the employee feature vector every ML dataset row is built from.
 *
 * `forEmployee` answers "what did this employee look like at $asOf": events
 * are counted only when their timestamp is on or before $asOf (training
 * attendance by session start, exams by submission, enrollments by
 * completion, recognitions by approval/recognition, KPIs by measurement
 * date, workforce records by period start), and the workforce features
 * cover the 12 months ending at $asOf — the same window ReadinessService
 * uses. Snapshot values with no history (competency level, skill level,
 * goal status, position fit) are the current ones; the data dictionary
 * says so. Missing data is 0, never null, for every numeric feature.
 */
class FeatureBuilder
{
    /** Exact CSV header, in order — the contract MlDataset/MlSynthesize/MlImport all obey. */
    public const HEADER = [
        'employee_code', 'cycle', 'source',
        'competency_avg', 'position_fit', 'skills_avg', 'goal_completion_pct', 'kpi_attainment_pct',
        'trainings_attended', 'exams_passed', 'exams_taken', 'courses_completed', 'recognitions_received',
        'attendance_rate', 'late_count', 'unexcused_absences', 'leave_days', 'tenure_months',
        'department', 'position_level',
        'readiness_level', 'next_performance_band',
    ];

    /** The 17 feature columns, in HEADER order — the model's input vector. */
    public const FEATURES = [
        'competency_avg', 'position_fit', 'skills_avg', 'goal_completion_pct', 'kpi_attainment_pct',
        'trainings_attended', 'exams_passed', 'exams_taken', 'courses_completed', 'recognitions_received',
        'attendance_rate', 'late_count', 'unexcused_absences', 'leave_days', 'tenure_months',
        'department', 'position_level',
    ];

    /** Allowed values for the readiness_level label ('' = unlabelled). */
    public const READINESS_LEVELS = ['ready', 'high_potential', 'not_ready'];

    /** Allowed values for the next_performance_band label ('' = unlabelled). */
    public const PERFORMANCE_BANDS = ['needs_attention', 'on_track', 'strong'];

    public function __construct(private PositionFitService $fit) {}

    /**
     * The 17 features (15 numeric + 2 categorical strings) for one employee
     * as of a point in time; defaults to now.
     *
     * @return array<string, int|float|string>
     */
    public function forEmployee(Employee $employee, ?CarbonInterface $asOf = null): array
    {
        $asOf = Carbon::parse($asOf ?? now());
        $employee->loadMissing(['department', 'jobPosition', 'competencies', 'skills']);

        $workforce = WorkforceRecord::where('employee_id', $employee->id)
            ->whereDate('period_start', '>=', $asOf->copy()->subMonthsNoOverflow(12)->toDateString())
            ->whereDate('period_start', '<=', $asOf->toDateString())
            ->get();

        return [
            'competency_avg' => round((float) $employee->competencies->whereNotNull('proficiency_level')->avg('proficiency_level'), 2),
            'position_fit' => $this->positionFit($employee),
            'skills_avg' => round((float) $employee->skills->avg('level'), 2),
            'goal_completion_pct' => $this->goalCompletion($employee),
            'kpi_attainment_pct' => $this->kpiAttainment($employee, $asOf),
            'trainings_attended' => Attendance::where('employee_id', $employee->id)
                ->whereIn('status', Attendance::ATTENDED)
                ->whereHas('session', fn ($q) => $q->where('start_time', '<=', $asOf))
                ->count(),
            'exams_passed' => $this->examAttempts($employee, $asOf, true)->count(),
            'exams_taken' => $this->examAttempts($employee, $asOf, false)->count(),
            'courses_completed' => Enrollment::where('employee_id', $employee->id)
                ->where('status', 'completed')
                ->where(fn ($q) => $q->where('completed_at', '<=', $asOf)->orWhereNull('completed_at'))
                ->count(),
            'recognitions_received' => Recognition::where('to_employee_id', $employee->id)
                ->where('status', 'approved')
                ->whereRaw('COALESCE(approved_at, recognized_at, created_at) <= ?', [$asOf])
                ->count(),
            'attendance_rate' => $workforce->isEmpty() ? 0.0 : round((float) $workforce->avg('attendance_rate'), 2),
            'late_count' => (int) $workforce->sum('late_count'),
            'unexcused_absences' => (int) $workforce->sum('unexcused_absences'),
            'leave_days' => (int) $workforce->sum('leave_days'),
            'tenure_months' => $employee->hire_date
                ? max(0, (int) $employee->hire_date->diffInMonths($asOf))
                : 0,
            'department' => $employee->department?->name ?? 'Unknown',
            'position_level' => $employee->jobPosition?->level ?? 'Unknown',
        ];
    }

    /** Feature values in FEATURES order, ready to append after the meta columns. */
    public function orderedValues(array $features): array
    {
        return array_map(fn (string $key) => $features[$key], self::FEATURES);
    }

    /**
     * The readiness_level label for the dataset command: the level on the
     * successor_pools row whose basis time is closest to but not after $asOf.
     */
    public function readinessLabel(Employee $employee, CarbonInterface $asOf): ?string
    {
        return SuccessorPool::where('employee_id', $employee->id)
            ->whereRaw('COALESCE(basis_calculated_at, updated_at) <= ?', [$asOf])
            ->orderByRaw('COALESCE(basis_calculated_at, updated_at) DESC')
            ->value('readiness_level');
    }

    /** PositionFitService fit percent; 0 when there is no position or it has no qualifications. */
    private function positionFit(Employee $employee): int
    {
        $position = $employee->jobPosition;

        if (! $position || ! $position->qualifications()->exists()) {
            return 0;
        }

        return (int) $this->fit->score($employee, $position)['fit_percent'];
    }

    /**
     * Share of the employee's countable goals that are completed — the same
     * denominator KpiCalculator uses for goals.completed (active + completed).
     */
    private function goalCompletion(Employee $employee): float
    {
        $counts = Goal::where('employee_id', $employee->id)
            ->whereIn('status', ['active', 'completed'])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = $counts->sum();

        return $total > 0 ? round(($counts->get('completed', 0) / $total) * 100, 2) : 0.0;
    }

    /**
     * Mean Kpi::attainment() over the employee's latest measurement per active
     * KPI at or before $asOf; 0 when there is nothing measured. Reuses the
     * model's own attainment rule (direction-aware, % of target).
     */
    private function kpiAttainment(Employee $employee, CarbonInterface $asOf): float
    {
        $latest = KpiMeasurement::where('employee_id', $employee->id)
            ->where('measured_at', '<=', $asOf)
            ->orderByDesc('measured_at')
            ->get()
            ->unique('kpi_id');

        if ($latest->isEmpty()) {
            return 0.0;
        }

        $kpis = Kpi::where('is_active', true)->whereIn('id', $latest->pluck('kpi_id'))->get()->keyBy('id');
        $attainments = [];
        foreach ($latest as $measurement) {
            $kpi = $kpis->get($measurement->kpi_id);
            $attainment = $kpi?->attainment((float) $measurement->measured_value);
            if ($attainment !== null) {
                $attainments[] = $attainment;
            }
        }

        return $attainments ? round(array_sum($attainments) / count($attainments), 2) : 0.0;
    }

    /** Attempts submitted at or before $asOf; passed = graded with a pass result. */
    private function examAttempts(Employee $employee, CarbonInterface $asOf, bool $passedOnly)
    {
        return ExamAttempt::where('employee_id', $employee->id)
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '<=', $asOf)
            ->when($passedOnly, fn ($q) => $q->where('passed', true));
    }
}
