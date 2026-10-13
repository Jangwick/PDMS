<?php

namespace App\Observers;

use App\Models\Attendance;
use App\Models\Competency;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\Enrollment;
use App\Models\Goal;
use App\Models\GoalUpdate;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Services\KpiCalculator;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps sourced KPIs in step with the module records they are calculated from.
 */
class KpiSourceObserver
{
    public function saved(Model $model): void
    {
        $this->recalculate($model, deleted: false);
    }

    public function deleted(Model $model): void
    {
        $this->recalculate($model, deleted: true);
    }

    private function recalculate(Model $model, bool $deleted): void
    {
        // KPI values are derived data: a failed recalculation is reported but
        // must not undo the record the user just saved.
        rescue(function () use ($model, $deleted) {
            $calculator = app(KpiCalculator::class);

            // Archiving or restoring a source row removes it from (or returns
            // it to) every KPI input, so it is recalculated like a delete.
            $gone = $deleted || $model->wasChanged('archived_at');

            if ($model instanceof Employee) {
                // Moving department or being archived changes which KPIs apply.
                if (! $deleted && ($model->wasChanged('department_id') || $model->wasChanged('archived_at'))) {
                    $calculator->recalculateEmployee($model);
                }

                return;
            }

            // [module, employee ids]. Null ids means the change moves everyone's
            // value: a lesson added to a course, or a parent record deleted or
            // archived, whose children leave the KPI inputs without firing events.
            [$module, $employeeIds] = match (true) {
                $model instanceof Goal => ['goals', [$model->employee_id, $model->getOriginal('employee_id')]],
                $model instanceof GoalUpdate => ['goals', [$model->goal?->employee_id]],
                $model instanceof EmployeeCompetency => ['competency', [$model->employee_id]],
                $model instanceof Enrollment => ['learning', [$model->employee_id]],
                $model instanceof Progress => ['learning', [$model->enrollment?->employee_id]],
                $model instanceof Attendance => ['training', [$model->employee_id]],
                $model instanceof Lesson && ($gone || $model->wasRecentlyCreated) => ['learning', null],
                $gone && ($model instanceof Course || $model instanceof CourseModule) => ['learning', null],
                $gone && ($model instanceof Training || $model instanceof TrainingSession) => ['training', null],
                $gone && $model instanceof Competency => ['competency', null],
                default => [null, []],
            };

            if (! $module) {
                return;
            }

            if ($employeeIds === null) {
                $calculator->recalculateModule($module);

                return;
            }

            Employee::findMany(array_unique(array_filter($employeeIds)))
                ->each(fn (Employee $employee) => $calculator->recalculateModule($module, $employee));
        });
    }
}
