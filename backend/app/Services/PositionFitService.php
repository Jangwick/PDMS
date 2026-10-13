<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\PositionQualification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Panel item 8: score an employee against a position's qualification list.
 *
 * Required items are pass/fail gates; the fit percentage is weighted points
 * earned over weighted points available across the auto-verifiable items.
 * Items the engine cannot verify come back as "manual_check" and stay out
 * of the denominator — a position whose items all need a manual review was
 * never actually scored, so it reports fit_percent null with the count
 * under manual_checks.
 */
class PositionFitService
{
    /** Relations the checks read off the employee record. */
    private const EMPLOYEE_LOADS = ['competencies', 'skills', 'attendance.session'];

    /** Relations the checks read off the position. */
    private const POSITION_LOADS = ['qualifications.competency', 'qualifications.skill', 'qualifications.training'];

    /**
     * Score one employee. For a list use forEmployees() — it eager-loads the
     * shared relations once instead of inside the per-employee loop.
     *
     * @return array{
     *     items: array<int, array{id: int, type: string, label: string, required: bool, weight: int, verdict: string, detail: string}>,
     *     required_met: int,
     *     required_total: int,
     *     manual_checks: int,
     *     fit_percent: int|null
     * }
     */
    public function score(Employee $employee, JobPosition $position): array
    {
        $position->loadMissing(self::POSITION_LOADS);
        $employee->loadMissing(self::EMPLOYEE_LOADS);

        return $this->evaluate($employee, $position);
    }

    /**
     * Score many employees against the same position. Accepts an Eloquent
     * builder, a collection, or a plain array of Employee models; returns
     * [employee_id => score array] — what the qualified-employees endpoint
     * feeds on.
     *
     * @return array<int, array>
     */
    public function forEmployees(JobPosition $position, Builder|Collection|array $employees): array
    {
        $position->loadMissing(self::POSITION_LOADS);

        $employees = $employees instanceof Builder
            ? $employees->with(self::EMPLOYEE_LOADS)->get()
            : EloquentCollection::make($employees instanceof Collection ? $employees->all() : $employees)
                ->loadMissing(self::EMPLOYEE_LOADS);

        $scores = [];
        foreach ($employees as $employee) {
            $scores[$employee->id] = $this->evaluate($employee, $position);
        }

        return $scores;
    }

    private function evaluate(Employee $employee, JobPosition $position): array
    {
        $items = [];
        $requiredMet = 0;
        $requiredTotal = 0;
        $manualChecks = 0;
        $earned = 0;
        $available = 0;

        foreach ($position->qualifications as $qualification) {
            [$verdict, $detail] = $this->check($qualification, $employee, $position);

            $items[] = [
                'id' => $qualification->id,
                'type' => $qualification->type,
                'label' => $this->label($qualification),
                'required' => (bool) $qualification->is_required,
                'weight' => (int) $qualification->weight,
                'verdict' => $verdict,
                'detail' => $detail,
            ];

            if ($qualification->is_required) {
                $requiredTotal++;
                if ($verdict === 'met') {
                    $requiredMet++;
                }
            }

            if ($verdict === 'manual_check') {
                $manualChecks++;
            } else {
                $available += $qualification->weight;
                if ($verdict === 'met') {
                    $earned += $qualification->weight;
                }
            }
        }

        return [
            'items' => $items,
            'required_met' => $requiredMet,
            'required_total' => $requiredTotal,
            'manual_checks' => $manualChecks,
            // No auto-checkable items means nothing was scored: null, not a 100 nobody earned.
            'fit_percent' => $available > 0 ? (int) round($earned / $available * 100) : ($manualChecks > 0 ? null : 100),
        ];
    }

    /** @return array{0: string, 1: string} [verdict, detail] */
    private function check(PositionQualification $qualification, Employee $employee, JobPosition $position): array
    {
        return match ($qualification->type) {
            'competency' => $this->checkLevel($employee->competencies->firstWhere('competency_id', $qualification->competency_id), $qualification, 'competency'),
            'skill' => $this->checkLevel($employee->skills->firstWhere('skill_id', $qualification->skill_id), $qualification, 'skill'),
            'training' => $this->checkTraining($qualification, $employee),
            'certification' => $this->checkCertification($qualification, $employee),
            'experience' => $this->checkExperience($qualification, $employee, $position),
            default => ['manual_check', 'Needs a manual review.'],
        };
    }

    /**
     * Shared rule for competency (employee_competencies.proficiency_level)
     * and skill (employee_skills.level): a linked row must exist, and when
     * min_level is set it has to be reached.
     *
     * @return array{0: string, 1: string}
     */
    private function checkLevel(?object $row, PositionQualification $qualification, string $kind): array
    {
        if (! $qualification->{$kind.'_id'}) {
            return ['manual_check', 'No '.$kind.' linked.'];
        }
        if (! $row) {
            return ['unmet', 'Not assessed.'];
        }

        $level = (int) ($row->proficiency_level ?? $row->level ?? 0);
        if ($qualification->min_level === null) {
            return ['met', 'level '.$level];
        }

        $detail = 'level '.$level.' of '.$qualification->min_level;

        return [$level >= $qualification->min_level ? 'met' : 'unmet', $detail];
    }

    /** @return array{0: string, 1: string} */
    private function checkTraining(PositionQualification $qualification, Employee $employee): array
    {
        if (! $qualification->training_id) {
            return ['manual_check', 'No training linked.'];
        }

        $row = $employee->attendance->first(function (Attendance $attendance) use ($qualification) {
            return (int) $attendance->session?->training_id === (int) $qualification->training_id
                && (in_array($attendance->status, Attendance::ATTENDED, true) || $attendance->certificate_granted_at !== null);
        });

        if (! $row) {
            return ['unmet', 'No recorded attendance.'];
        }

        return ['met', $row->certificate_granted_at ? 'certificate granted' : 'attended'];
    }

    /** @return array{0: string, 1: string} */
    private function checkCertification(PositionQualification $qualification, Employee $employee): array
    {
        if (! $qualification->competency_id) {
            return ['manual_check', 'No competency linked.'];
        }

        $row = $employee->competencies->firstWhere('competency_id', $qualification->competency_id);

        return $row && $row->certified_at
            ? ['met', 'certified '.$row->certified_at->toDateString()]
            : ['unmet', 'Not certified.'];
    }

    /** @return array{0: string, 1: string} */
    private function checkExperience(PositionQualification $qualification, Employee $employee, JobPosition $position): array
    {
        // min_level doubles as the required years; the position's own
        // experience_years_required is the fallback.
        $required = $qualification->min_level ?: ($position->experience_years_required ?? 0);
        $years = $employee->hire_date ? (int) $employee->hire_date->diffInYears(now()) : 0;

        return [$years >= $required ? 'met' : 'unmet', $required > 0 ? $years.' yrs of '.$required : $years.' yrs'];
    }

    private function label(PositionQualification $qualification): string
    {
        $name = match ($qualification->type) {
            'competency', 'certification' => $qualification->competency?->name,
            'skill' => $qualification->skill?->name,
            'training' => $qualification->training?->title,
            default => null,
        };

        return $name ?? $qualification->description ?? ucfirst($qualification->type);
    }
}
