<?php

namespace App\Services;

use App\Http\Middleware\CacheApiResponse;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\Enrollment;
use App\Models\Goal;
use App\Models\GoalUpdate;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\Lesson;
use App\Models\Progress;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Calculates sourced KPIs from module data and stores the result as the
 * employee's measurement for the KPI's current period.
 *
 * A sourced KPI has at most one measurement per employee per period
 * (measured_at is the period start). The row for the current period is the
 * employee's current value; rows of earlier periods are history.
 */
class KpiCalculator
{
    /**
     * Current value for one employee, or null when they have no records to measure yet.
     */
    public function valueFor(Kpi $kpi, Employee $employee): ?float
    {
        return $this->valuesFor($kpi, [$employee->id])[$employee->id] ?? null;
    }

    /**
     * Current values keyed by employee id. Employees with nothing to measure are absent.
     *
     * @return array<int, float>
     */
    public function valuesFor(Kpi $kpi, array $employeeIds): array
    {
        $values = match ($kpi->source) {
            'goals.progress' => $this->goalProgress($employeeIds),
            'goals.completed' => $this->share(Goal::whereIn('status', ['active', 'completed']), $employeeIds, ['completed']),
            'competency.avg_level' => EmployeeCompetency::whereIn('employee_id', $employeeIds)
                ->whereNotNull('proficiency_level')
                // Profiles of an archived competency stop counting.
                ->whereHas('competency')
                ->groupBy('employee_id')
                ->selectRaw('employee_id, avg(proficiency_level) as value')
                ->pluck('value', 'employee_id')
                ->all(),
            // Enrollments into an archived course and marks on sessions of an
            // archived training leave the KPI inputs with their parents.
            'learning.courses_completed' => $this->share(Enrollment::where('status', '!=', 'dropped')->whereHas('course'), $employeeIds, ['completed']),
            'learning.lessons_completed' => $this->lessonsCompleted($employeeIds),
            'training.attendance_rate' => $this->share(Attendance::where('status', '!=', 'excused')->whereHas('session.training'), $employeeIds, ['present', 'late']),
            default => [],
        };

        return array_map(fn ($value) => round((float) $value, 2), $values);
    }

    /**
     * Write one employee's value for the current period, updating the
     * period's row in place. No data, or an employee the KPI no longer
     * applies to, means no row.
     */
    public function recalculate(Kpi $kpi, Employee $employee): void
    {
        if (! $kpi->isSourced() || ! $kpi->is_active) {
            return;
        }

        // ponytail: two simultaneous writes for one employee could each insert
        // this period's row; add a unique index if duplicates ever show up.
        $measurement = KpiMeasurement::firstOrNew([
            'kpi_id' => $kpi->id,
            'employee_id' => $employee->id,
            'measured_at' => $this->periodStart($kpi),
        ]);
        $value = $this->inScope($kpi, $employee) ? $this->valueFor($kpi, $employee) : null;

        if ($value === null) {
            if (! $measurement->exists) {
                return;
            }
            $measurement->delete();
        } elseif (! $measurement->exists || (float) $measurement->measured_value !== $value) {
            $this->setValue($measurement, $value);
        } else {
            return;
        }

        // GET /kpis is response-cached; make the next read see the new value.
        rescue(fn () => CacheApiResponse::flush(), report: false);
    }

    /**
     * Recalculate everyone the KPI applies to in a fixed number of queries,
     * and drop current rows of employees it no longer applies to.
     */
    public function backfill(Kpi $kpi): void
    {
        if (! $kpi->isSourced() || ! $kpi->is_active) {
            return;
        }

        $periodStart = $this->periodStart($kpi);
        $employeeIds = Employee::when($kpi->department_id, fn (Builder $query, $id) => $query->where('department_id', $id))
            ->pluck('id')
            ->all();
        $values = $this->valuesFor($kpi, $employeeIds);
        $existing = KpiMeasurement::where('kpi_id', $kpi->id)
            ->where('measured_at', $periodStart)
            ->get()
            ->keyBy('employee_id');

        $new = [];
        foreach ($values as $employeeId => $value) {
            $measurement = $existing->pull($employeeId);

            if (! $measurement) {
                $new[] = [
                    'kpi_id' => $kpi->id,
                    'employee_id' => $employeeId,
                    'measured_value' => $value,
                    'measured_at' => $periodStart,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            } elseif ((float) $measurement->measured_value !== $value) {
                $this->setValue($measurement, $value);
            }
        }

        // Rows still left belong to employees who are out of scope or have no data any more.
        KpiMeasurement::whereKey($existing->modelKeys())->delete();
        KpiMeasurement::insert($new);

        $kpi->calculated_at = now();
        Kpi::withoutTimestamps(fn () => $kpi->saveQuietly());

        rescue(fn () => CacheApiResponse::flush(), report: false);
    }

    /**
     * Start the current period if nothing has calculated this KPI since it
     * began. Without a scheduler, the first read or change in a period does it.
     */
    public function ensureCurrent(Kpi $kpi): void
    {
        if ($kpi->isSourced() && $kpi->is_active && $this->isStale($kpi)) {
            $this->backfill($kpi);
        }
    }

    /**
     * Recalculate the active KPIs fed by one module ("goals", "learning", ...),
     * for one employee or, when none is given, for everyone in scope.
     */
    public function recalculateModule(string $module, ?Employee $employee = null): void
    {
        $kpis = Kpi::where('is_active', true)->where('source', 'like', $module.'.%')->get();

        foreach ($kpis as $kpi) {
            if (! $employee || $this->isStale($kpi)) {
                $this->backfill($kpi);
            } elseif ($this->inScope($kpi, $employee)) {
                $this->recalculate($kpi, $employee);
            }
        }
    }

    /**
     * Recalculate every sourced KPI for one employee, including dropping
     * their rows on KPIs that stopped applying (a department move).
     */
    public function recalculateEmployee(Employee $employee): void
    {
        Kpi::where('is_active', true)->where('source', '!=', 'manual')->get()
            ->each(fn (Kpi $kpi) => $this->recalculate($kpi, $employee));
    }

    public function periodStart(Kpi $kpi): CarbonInterface
    {
        return match ($kpi->frequency) {
            'daily' => now()->startOfDay(),
            'weekly' => now()->startOfWeek(),
            'quarterly' => now()->startOfQuarter(),
            'yearly' => now()->startOfYear(),
            default => now()->startOfMonth(),
        };
    }

    private function isStale(Kpi $kpi): bool
    {
        return ! $kpi->calculated_at || $kpi->calculated_at->lt($this->periodStart($kpi));
    }

    private function inScope(Kpi $kpi, Employee $employee): bool
    {
        return ! $kpi->department_id || (int) $kpi->department_id === (int) $employee->department_id;
    }

    private function setValue(KpiMeasurement $measurement, float $value): void
    {
        $measurement->measured_value = $value;
        // An AI note explains one specific value, so it goes when the value does.
        $measurement->ai_insight = null;
        $measurement->ai_insight_at = null;
        $measurement->save();
    }

    /**
     * Weighted average of each goal's latest progress. Completed goals count
     * as 100; goals with no update yet count as 0. When no goal carries a
     * weight, every goal counts equally.
     */
    private function goalProgress(array $employeeIds): array
    {
        $progress = fn (Goal $goal) => $goal->status === 'completed' ? 100.0 : (float) $goal->latest_progress;

        return Goal::whereIn('employee_id', $employeeIds)
            ->whereIn('status', ['active', 'completed'])
            ->addSelect(['latest_progress' => GoalUpdate::select('progress_percent')
                ->whereColumn('goal_id', 'goals.id')
                ->latest('id')
                ->limit(1)])
            ->get()
            ->groupBy('employee_id')
            ->map(function (Collection $goals) use ($progress) {
                $totalWeight = (float) $goals->sum('weight');

                return $totalWeight > 0
                    ? $goals->sum(fn (Goal $goal) => $progress($goal) * (float) $goal->weight) / $totalWeight
                    : $goals->avg($progress);
            })
            ->all();
    }

    /**
     * Completed lessons as a share of all lessons in each employee's
     * enrolled (not dropped) courses.
     */
    private function lessonsCompleted(array $employeeIds): array
    {
        $enrollments = Enrollment::whereIn('employee_id', $employeeIds)
            ->where('status', '!=', 'dropped')
            ->whereHas('course')
            ->get(['id', 'employee_id', 'course_id']);

        if ($enrollments->isEmpty()) {
            return [];
        }

        $lessonsPerCourse = Lesson::join('course_modules', 'course_modules.id', '=', 'lessons.course_module_id')
            // The join side bypasses the scope: archived modules count no lessons.
            ->whereNull('course_modules.archived_at')
            ->whereIn('course_modules.course_id', $enrollments->pluck('course_id')->unique())
            ->groupBy('course_modules.course_id')
            ->selectRaw('course_modules.course_id, count(*) as total')
            ->pluck('total', 'course_id');
        $completedPerEnrollment = Progress::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->where('is_completed', true)
            ->groupBy('enrollment_id')
            ->selectRaw('enrollment_id, count(*) as total')
            ->pluck('total', 'enrollment_id');

        $values = [];
        foreach ($enrollments->groupBy('employee_id') as $employeeId => $own) {
            $total = $own->sum(fn (Enrollment $enrollment) => $lessonsPerCourse->get($enrollment->course_id, 0));
            if ($total > 0) {
                $completed = $own->sum(fn (Enrollment $enrollment) => $completedPerEnrollment->get($enrollment->id, 0));
                $values[$employeeId] = min($completed / $total * 100, 100);
            }
        }

        return $values;
    }

    /**
     * Per employee, the percentage of the query's rows whose status is one of $good.
     */
    private function share(Builder $query, array $employeeIds, array $good): array
    {
        return $query->whereIn('employee_id', $employeeIds)
            ->selectRaw('employee_id, status, count(*) as total')
            ->groupBy('employee_id', 'status')
            ->get()
            ->groupBy('employee_id')
            ->map(fn (Collection $counts) => $counts->whereIn('status', $good)->sum('total') / $counts->sum('total') * 100)
            ->all();
    }
}
