<?php

namespace App\Services;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pulls the HR master data and timesheets from the central gateway into PDMS
 * (integration plan flows 1, 2, 7 and 8). HR1 is the master for departments,
 * positions and employees: new ones are added, changed ones updated and
 * separated employees archived. PDMS's own fields (qualifications, vacancies,
 * reviews, ...) are never touched. Each row is matched by its gateway id first,
 * then by department code, position title within its department, or employee
 * email, and the gateway id is stored on the match.
 *
 * The gateway documents its request bodies but not its responses, so every field
 * is read under the names it is likely to have (snake_case as /hrms/jobs uses, or
 * camelCase as its request bodies use).
 */
class GatewaySync
{
    use ValidatesWorkforceRows;

    public const STEPS = ['departments', 'positions', 'employees', 'timesheets'];

    private const SEPARATED = ['terminated', 'resigned', 'separated', 'retired', 'dismissed', 'end of contract', 'endo'];

    public function __construct(private GatewayClient $gateway) {}

    /** Runs every step; one failing endpoint does not stop the others. */
    public function run(?User $by = null): array
    {
        $by ??= User::role('Admin')->orderBy('id')->first();
        $results = [];

        foreach (self::STEPS as $step) {
            $result = ['created' => 0, 'updated' => 0, 'archived' => 0, 'skipped' => 0, 'errors' => []];
            try {
                $rows = $this->gateway->list(match ($step) {
                    'departments' => '/hrms/departments',
                    'positions' => '/hrms/positions',
                    'employees' => '/hrms/employees',
                    'timesheets' => '/wfm/timesheets',
                });
                foreach ($rows as $i => $row) {
                    try {
                        $outcome = match ($step) {
                            'departments' => $this->department((array) $row),
                            'positions' => $this->position((array) $row),
                            'employees' => $this->employee((array) $row, $by),
                            'timesheets' => $this->timesheet((array) $row),
                        };
                        $result[$outcome]++;
                    } catch (Throwable $e) {
                        $result['skipped']++;
                        if (count($result['errors']) < 10) {
                            $result['errors'][] = "Row {$i}: ".$e->getMessage();
                        }
                    }
                }
                $result['received'] = count($rows);
                // Field names only (no values) of the first row, to check the mapping against what the gateway really sends.
                $result['fields'] = array_keys(\Illuminate\Support\Arr::dot((array) ($rows[0] ?? [])));
            } catch (Throwable $e) {
                $result['failed'] = $e->getMessage();
            }
            $results[$step] = $result;
        }

        AuditLog::create([
            'user_id' => $by?->id,
            'action' => 'gateway_sync',
            'entity_type' => 'gateway',
            'status' => collect($results)->contains(fn ($r) => isset($r['failed'])) ? 'failure' : 'success',
            'method' => 'POST',
            'description' => 'Gateway sync: '.collect($results)->map(fn ($r, $step) => isset($r['failed'])
                ? "{$step} failed"
                : "{$step} {$r['created']} new, {$r['updated']} updated, {$r['skipped']} skipped")->implode('; '),
            'metadata' => $results,
        ]);

        return $results;
    }

    private function department(array $row): string
    {
        $id = $this->id($row);
        $code = $this->pick($row, ['code', 'department_code', 'departmentCode']);
        $name = $this->pick($row, ['name', 'department_name', 'departmentName']);
        if (! $code || ! $name) {
            throw new \InvalidArgumentException('Department without code or name.');
        }

        $department = Department::withArchived()->where('gateway_id', $id)->first()
            ?? Department::withArchived()->whereRaw('lower(code) = ?', [Str::lower($code)])->first();

        return $this->save($department ?? new Department(['is_active' => true]), [
            'gateway_id' => $id,
            'code' => $code,
            'name' => $name,
            'description' => $this->pick($row, ['description']) ?? $department?->description,
        ]);
    }

    private function position(array $row): string
    {
        $id = $this->id($row);
        $title = $this->pick($row, ['title', 'position_title', 'positionTitle', 'name']);
        if (! $title) {
            throw new \InvalidArgumentException('Position without title.');
        }
        $departmentId = $this->departmentId($row);

        $position = JobPosition::withArchived()->where('gateway_id', $id)->first()
            ?? JobPosition::withArchived()->where('department_id', $departmentId)->whereRaw('lower(title) = ?', [Str::lower($title)])->first();

        return $this->save($position ?? new JobPosition([
            'code' => 'GW-'.Str::upper(Str::substr(str_replace('-', '', $id), 0, 8)),
            'is_active' => true,
        ]), [
            'gateway_id' => $id,
            'title' => $title,
            'department_id' => $departmentId ?? $position?->department_id,
        ]);
    }

    private function employee(array $row, ?User $by): string
    {
        $id = $this->id($row);
        $email = Str::lower((string) $this->pick($row, ['email', 'work_email', 'workEmail', 'user.email']));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Employee without a valid email.');
        }
        $name = $this->pick($row, ['full_name', 'fullName', 'name'])
            ?? trim($this->pick($row, ['first_name', 'firstName'], '').' '.$this->pick($row, ['last_name', 'lastName'], ''));
        $separated = in_array(Str::lower((string) $this->pick($row, ['employment_status', 'employmentStatus', 'status'], '')), self::SEPARATED, true);
        $departmentId = $this->departmentId($row);
        $positionId = $this->positionId($row);

        $employee = Employee::withArchived()->where('gateway_id', $id)->first()
            ?? Employee::withArchived()->whereHas('user', fn ($q) => $q->withArchived()->whereRaw('lower(email) = ?', [$email]))->first();

        if (! $employee && $separated) {
            return 'skipped'; // someone who already left: nothing to create
        }

        return DB::transaction(function () use ($row, $id, $email, $name, $separated, $departmentId, $positionId, $employee, $by) {
            if (! $employee) {
                if (! $departmentId || ! $positionId) {
                    throw new \InvalidArgumentException("{$email}: department or position not synced yet.");
                }
                if (User::withArchived()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    throw new \InvalidArgumentException("{$email}: a PDMS account already uses this email.");
                }

                // The password lives in the gateway (sign-in checks it there); this one is never told to anyone.
                $user = User::create(['name' => $name ?: $email, 'email' => $email, 'password' => Hash::make(Str::random(48))]);
                $user->assignRole('Employee');

                $code = $this->pick($row, ['employee_no', 'employeeNo', 'employee_number', 'employee_code', 'employeeCode']);
                (new Employee)->forceFill([
                    'user_id' => $user->id,
                    'gateway_id' => $id,
                    'department_id' => $departmentId,
                    'job_position_id' => $positionId,
                    'employee_code' => $code && ! Employee::withArchived()->where('employee_code', $code)->exists()
                        ? $code
                        : 'GW-'.Str::upper(Str::substr(str_replace('-', '', $id), 0, 8)),
                    'hire_date' => $this->date($this->pick($row, ['hire_date', 'hireDate', 'date_hired', 'dateHired', 'created_at', 'createdAt'])) ?? now()->toDateString(),
                    'status' => 'active',
                ])->save();

                return 'created';
            }

            $employee->forceFill(array_filter([
                'gateway_id' => $id,
                'department_id' => $departmentId,
                'job_position_id' => $positionId,
                'status' => $separated ? 'terminated' : null,
            ]))->save();

            // HR1 may rename or re-address a plain Employee account and archive it on separation.
            // Admin and Trainer accounts are only linked: a record in another system must never
            // change their sign-in email or deactivate them; that stays a PDMS Admin's decision.
            $user = $employee->user()->withArchived()->first();
            $privileged = $user && $user->getRoleNames()->diff(['Employee'])->isNotEmpty();
            if ($user && ! $privileged) {
                $emailFree = ! User::withArchived()->whereRaw('lower(email) = ?', [$email])->where('id', '!=', $user->id)->exists();
                $user->forceFill(array_filter(['name' => $name ?: null, 'email' => $emailFree ? $email : null]))->save();
            }

            if ($separated && ! $privileged && ! $employee->isArchived() && $by) {
                $employee->archive($by, 'Separated in HR1 (gateway sync)');

                return 'archived';
            }

            return 'updated';
        });
    }

    /** One cutoff timesheet → one workforce record (same upsert key as the HR2 feed). */
    private function timesheet(array $row): string
    {
        $gatewayEmployee = (string) $this->pick($row, ['employee_id', 'employeeId', 'employee.id']);
        $employee = Employee::where('gateway_id', $gatewayEmployee)->first();
        if (! $employee) {
            throw new \InvalidArgumentException("Timesheet for an employee not synced yet ({$gatewayEmployee}).");
        }

        $present = $this->number($row, ['days_present', 'daysPresent', 'days_worked', 'daysWorked', 'total_days_worked', 'present_days']);
        $absent = $this->number($row, ['days_absent', 'daysAbsent', 'absences', 'absent_days', 'total_absences']);
        $leave = $this->number($row, ['leave_days', 'leaveDays', 'days_on_leave']);
        $overtimeMinutes = $this->number($row, ['overtime_minutes', 'overtimeMinutes', 'total_overtime_minutes'], null);

        $data = [
            'employee_code' => $employee->employee_code,
            'period_start' => $this->date($this->pick($row, ['cutoff_start', 'cutoffStart', 'period_start', 'periodStart', 'start_date', 'startDate'])),
            'period_end' => $this->date($this->pick($row, ['cutoff_end', 'cutoffEnd', 'period_end', 'periodEnd', 'end_date', 'endDate'])),
            'scheduled_days' => $this->number($row, ['scheduled_days', 'scheduledDays', 'working_days', 'workingDays', 'total_working_days'], null)
                ?? $present + $absent + $leave,
            'days_present' => $present,
            'days_absent' => $absent,
            'late_count' => $this->number($row, ['late_count', 'lateCount', 'tardy_count', 'tardiness_count', 'times_late']),
            'total_late_minutes' => $this->number($row, ['total_late_minutes', 'late_minutes', 'lateMinutes', 'tardiness_minutes', 'tardinessMinutes', 'total_tardiness_minutes']),
            'overtime_hours' => $overtimeMinutes !== null
                ? round($overtimeMinutes / 60, 2)
                : $this->number($row, ['overtime_hours', 'overtimeHours', 'ot_hours', 'total_overtime_hours']),
            'leave_days' => $leave,
            'unexcused_absences' => $this->number($row, ['unexcused_absences', 'unexcusedAbsences']),
            'disciplinary_actions' => $this->number($row, ['disciplinary_actions', 'disciplinaryActions']),
            'external_ref' => 'GW-TS-'.$this->id($row),
        ];

        [$valid, $error] = $this->validateWorkforceRow($data, $employee->id);
        if ($error !== null) {
            throw new \InvalidArgumentException($error);
        }

        return $this->persistWorkforceRow($valid, 'hr2_api', $row)->wasRecentlyCreated ? 'created' : 'updated';
    }

    private function save($model, array $values): string
    {
        $created = ! $model->exists;
        $model->forceFill($values)->save();

        return $created ? 'created' : 'updated';
    }

    private function departmentId(array $row): ?int
    {
        $gatewayId = $this->pick($row, ['department_id', 'departmentId', 'department.id']);
        $code = $this->pick($row, ['department_code', 'departmentCode', 'department.code']);

        return Department::withArchived()->where('gateway_id', $gatewayId)->value('id')
            ?? ($code ? Department::withArchived()->whereRaw('lower(code) = ?', [Str::lower($code)])->value('id') : null);
    }

    private function positionId(array $row): ?int
    {
        return JobPosition::withArchived()->where('gateway_id', $this->pick($row, ['position_id', 'positionId', 'position.id']))->value('id');
    }

    private function id(array $row): string
    {
        $id = $this->pick($row, ['id', 'uuid']);
        if (! $id) {
            throw new \InvalidArgumentException('Row without an id.');
        }

        return (string) $id;
    }

    private function pick(array $row, array $keys, $default = null)
    {
        foreach ($keys as $key) {
            $value = data_get($row, $key);
            if ($value !== null && $value !== '') {
                return is_string($value) ? trim($value) : $value;
            }
        }

        return $default;
    }

    private function number(array $row, array $keys, $default = 0)
    {
        $value = $this->pick($row, $keys);

        return is_numeric($value) ? $value + 0 : $default;
    }

    private function date($value): ?string
    {
        try {
            return $value ? Carbon::parse($value)->timezone(config('app.business_timezone', 'Asia/Manila'))->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
