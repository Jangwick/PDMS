<?php

namespace App\Services;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\AuditLog;
use App\Models\Competency;
use App\Models\Department;
use App\Models\Employee;
use App\Models\GatewayExport;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Exchanges data with the central gateway (integration plan flows 1, 2, 7 and 8, and
 * the gateway's PDMS module). Pulls the HR master data and the workforce records the
 * gateway aggregates from WFM into PDMS, and pushes PDMS's competencies, KPIs, goals,
 * reviews and recognitions into the gateway's PDMS module, each row once. HR1 is the master for departments,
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

    public const STEPS = ['departments', 'positions', 'employees', 'workforce', 'competencies', 'kpis', 'goals', 'reviews', 'recognitions', 'review-results'];

    /** Steps that send PDMS rows to the gateway's PDMS module (POST only, so each row is sent once). */
    public const PUSH = ['competencies' => '/pdms/competencies', 'kpis' => '/pdms/kpis', 'goals' => '/pdms/goals',
        'reviews' => '/pdms/performance-reviews', 'recognitions' => '/pdms/recognitions'];

    /** Rows sent per step and run, so one sync never floods the gateway. */
    private const PUSH_BATCH = 100;

    private const SEPARATED = ['terminated', 'resigned', 'separated', 'retired', 'dismissed', 'end of contract', 'endo'];

    public function __construct(private GatewayClient $gateway) {}

    /** Runs every step; one failing endpoint does not stop the others. */
    /** When this run must stop starting new rows (unix time), so it ends cleanly before the server limit. */
    private float $deadline = INF;

    /** Lookups remembered for one run: gateway id or code → PDMS id. */
    private array $departmentIds = [];

    private array $positionIds = [];

    /** Gateway ids of the reviews PDMS itself pushed, so a pull does not re-import them (loaded once per run). */
    private ?array $pushedReviewIds = null;

    /** Imported review cycles found/created this run, by name, so each name is resolved once. */
    private array $importedCycles = [];

    public function run(?User $by = null): array
    {
        // PHP's default 30 s is far too short for a full sync against a slow gateway (it was cut off
        // half-way). Ask for 280 s (Vercel stops a request at 300 s) and stop starting new rows at the
        // budget, so the run always finishes, logs what it did, and the next sync carries on from there.
        $budget = (int) config('services.gateway.time_budget', 240);
        if (function_exists('set_time_limit')) {
            @set_time_limit($budget + 40);
        }
        $this->deadline = microtime(true) + $budget;
        $by ??= User::role('Admin')->orderBy('id')->first();
        $results = [];

        foreach (self::STEPS as $step) {
            $result = ['created' => 0, 'updated' => 0, 'archived' => 0, 'skipped' => 0, 'errors' => []];
            try {
                if (isset(self::PUSH[$step])) {
                    $this->push($step, $result);
                    $results[$step] = $result;

                    continue;
                }
                if ($step === 'workforce') {
                    $this->refreshWorkforce($result);
                }
                $rows = $this->gateway->list(match ($step) {
                    'departments' => '/hrms/departments',
                    'positions' => '/hrms/positions',
                    'employees' => '/hrms/employees',
                    'workforce' => '/pdms/workforce-records',
                    'review-results' => '/pdms/performance-reviews',
                });
                foreach ($rows as $i => $row) {
                    if ($this->outOfTime($result)) {
                        break;
                    }
                    try {
                        $outcome = match ($step) {
                            'departments' => $this->department((array) $row),
                            'positions' => $this->position((array) $row),
                            'employees' => $this->employee((array) $row, $by),
                            'workforce' => $this->workforce((array) $row),
                            'review-results' => $this->reviewResult((array) $row, $by),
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
                $result['fields'] = array_keys(Arr::dot((array) ($rows[0] ?? [])));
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

    /** Ask the gateway to fold this month's live WFM attendance into its PDMS workforce records first. */
    private function refreshWorkforce(array &$result): void
    {
        $tz = config('app.business_timezone', 'Asia/Manila');
        try {
            $this->gateway->post('/pdms/workforce-records/sync-from-wfm', [
                'period_start' => now($tz)->startOfMonth()->toDateString(),
                'period_end' => now($tz)->endOfMonth()->toDateString(),
            ]);
        } catch (Throwable $e) {
            // A 5xx here is the gateway failing on its own side (e.g. a missing WFM table), not a PDMS
            // problem. PDMS still reads whatever workforce records the gateway already holds, below.
            $result['errors'][] = preg_match('/answered 5\d\d/', $e->getMessage())
                ? "WFM refresh skipped — the gateway could not aggregate WFM attendance (its own server error; report to the WFM/gateway team). PDMS still imports any records the gateway already holds. Detail: {$e->getMessage()}"
                : 'WFM refresh skipped: '.$e->getMessage();
        }
    }

    /**
     * One workforce record from the gateway's PDMS module. It uses PDMS's own fields, so it
     * goes through the same checks and upsert as the HR2 feed. The employee is matched by
     * employee_code (HR1's employee number, which the employee sync uses for new employees).
     */
    private function workforce(array $row): string
    {
        $code = (string) ($row['employee_code'] ?? '');
        $employee = Employee::where('employee_code', $code)->first();
        if (! $employee) {
            throw new \InvalidArgumentException("Unknown employee_code '{$code}'.");
        }

        [$valid, $error] = $this->validateWorkforceRow(Arr::only($row, [
            'employee_code', 'period_start', 'period_end', 'scheduled_days', 'days_present', 'days_absent', 'late_count',
            'total_late_minutes', 'overtime_hours', 'leave_days', 'unexcused_absences', 'disciplinary_actions', 'external_ref',
        ]), $employee->id);
        if ($error !== null) {
            throw new \InvalidArgumentException($error);
        }

        return $this->persistWorkforceRow($valid, 'hr2_api', $row)->wasRecentlyCreated ? 'created' : 'updated';
    }

    /**
     * One performance review from the gateway's PDMS module (for example one ESFA posts for a
     * support agent). Imported reviews are kept strictly apart from PDMS's own: each lands in a
     * cycle created and tracked as an import (never an existing internal cycle), so the upsert on
     * (cycle, employee) can only ever touch an imported review, never overwrite an internal one.
     * The feed is untrusted, so a row is refused — not guessed at — when it has no gateway id, an
     * out-of-range score or an unknown status; PDMS's own pushed reviews are skipped.
     */
    private function reviewResult(array $row, ?User $by): string
    {
        $gatewayId = (string) $this->pick($row, ['id', 'uuid'], '');
        if ($gatewayId === '') {
            throw new \InvalidArgumentException('Review has no gateway id; refused rather than imported unidentified.');
        }
        $this->pushedReviewIds ??= GatewayExport::where('model_type', 'reviews')->whereNotNull('gateway_id')->pluck('gateway_id')->all();
        if (in_array($gatewayId, $this->pushedReviewIds, true)) {
            return 'skipped'; // PDMS's own review, pushed earlier — not ours to re-import
        }

        $gwEmployeeId = (string) $this->pick($row, ['employee_id', 'employeeId', 'employee.id'], '');
        $employee = $gwEmployeeId === '' ? null : Employee::where('gateway_id', $gwEmployeeId)->first();
        if (! $employee) {
            throw new \InvalidArgumentException("No PDMS employee is linked to HR1 id '{$gwEmployeeId}'.");
        }

        $status = $this->reviewStatus($this->pick($row, ['status']));
        $score = $this->pick($row, ['score', 'overall_score', 'overallScore']);
        if ($score !== null && (! is_numeric($score) || $score < 0 || $score > 100)) {
            throw new \InvalidArgumentException("Review score '{$score}' is outside the 0–100 range.");
        }

        $review = PerformanceReview::updateOrCreate(
            ['performance_cycle_id' => $this->importedCycle($row, $by)->id, 'employee_id' => $employee->id],
            [
                'manager_id' => $by?->id, // the account importing it; the external source names no PDMS manager
                'status' => $status,
                'overall_score' => $score === null ? null : (float) $score,
                'summary' => $this->pick($row, ['comments', 'summary', 'comment', 'notes']),
            ],
        );

        return $review->wasRecentlyCreated ? 'created' : 'updated';
    }

    /**
     * The cycle an imported review belongs to: an existing import-tracked cycle of the same name,
     * or a new one created and marked as an import in gateway_exports. It never matches or writes to
     * an internal PDMS cycle, so imported reviews can never collide with or overwrite internal ones.
     */
    private function importedCycle(array $row, ?User $by): PerformanceCycle
    {
        $name = (string) $this->pick($row, ['cycle_name', 'cycleName', 'cycle.name', 'cycle'], 'External review');
        if (isset($this->importedCycles[$name])) {
            return $this->importedCycles[$name];
        }

        $importedIds = GatewayExport::where('model_type', 'review-cycle')->pluck('model_id');
        $cycle = PerformanceCycle::whereIn('id', $importedIds)->where('name', $name)->first();
        if (! $cycle) {
            // start/end are required columns the gateway does not send, so the bucket is dated to today.
            // Marked 'closed': it holds finished external results, not an open PDMS review cycle.
            $cycle = PerformanceCycle::create([
                'name' => $name, 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
                'status' => 'closed', 'created_by' => $by?->id,
            ]);
            GatewayExport::create(['model_type' => 'review-cycle', 'model_id' => $cycle->id]);
        }

        return $this->importedCycles[$name] = $cycle;
    }

    /** The gateway's status words are title-case ("Completed"); PDMS stores the lower_snake enum. An empty status on a results feed is a finished review; an unknown one is refused, never guessed. */
    private function reviewStatus(?string $status): string
    {
        $value = Str::lower(str_replace([' ', '-'], '_', trim((string) $status)));
        if ($value === '') {
            return 'completed';
        }
        if (! in_array($value, ['pending', 'self_review', 'manager_review', 'completed'], true)) {
            throw new \InvalidArgumentException("Review has an unrecognised status '{$status}'.");
        }

        return $value;
    }

    /**
     * Send the PDMS rows of one type the gateway does not have yet. A row whose employee is
     * not linked to HR1 yet waits for a later run; a refused sign-in stops the step.
     */
    private function push(string $type, array &$result): void
    {
        $sent = GatewayExport::where('model_type', $type)->pluck('model_id');
        $rows = (match ($type) {
            'competencies' => Competency::with('category')->where('is_active', true),
            'kpis' => Kpi::where('is_active', true),
            'goals' => Goal::with('employee'),
            'reviews' => PerformanceReview::with(['employee', 'cycle']),
            'recognitions' => Recognition::with(['toEmployee', 'fromEmployee', 'category'])->where('status', 'approved'),
        })->whereNotIn('id', $sent)->orderBy('id')->limit(self::PUSH_BATCH)->get();

        $result['received'] = $rows->count();
        $waiting = 0;
        foreach ($rows as $model) {
            if ($this->outOfTime($result)) {
                break;
            }
            $body = $this->payload($type, $model);
            if ($body === null) {
                $waiting++;
                $result['skipped']++;

                continue;
            }
            try {
                $created = $this->gateway->post(self::PUSH[$type], $body);
            } catch (Throwable $e) {
                if (preg_match('/answered 40[13]|did not sign in|not an email/', $e->getMessage())) {
                    throw $e;
                }
                $result['skipped']++;
                if (count($result['errors']) < 10) {
                    $result['errors'][] = "#{$model->id}: ".$e->getMessage();
                }

                continue;
            }
            GatewayExport::create(['model_type' => $type, 'model_id' => $model->id, 'gateway_id' => isset($created['id']) ? (string) $created['id'] : null]);
            $result['created']++;
        }
        if ($waiting) {
            $result['errors'][] = "{$waiting} not sent: their employee is not an HR1 employee (only PDMS has them), so the gateway has nobody to attach them to.";
        }
    }

    /** The gateway's body for one PDMS row, or null while its employee has no HR1 link. */
    private function payload(string $type, $m): ?array
    {
        $title = fn (?string $status) => $status === 'active' ? 'In Progress' : Str::headline((string) $status);

        return match ($type) {
            'competencies' => array_filter([
                'code' => 'PDMS-C-'.$m->id,
                'name' => $m->name,
                'category' => $m->category?->name,
                'description' => $m->description,
            ], fn ($v) => $v !== null),
            'kpis' => array_filter([
                'name' => $m->name,
                'source' => $m->source,
                'unit' => $m->unit,
                'target_value' => $m->target_value === null ? null : (float) $m->target_value,
                'direction' => $m->direction,
                'frequency' => $m->frequency,
            ], fn ($v) => $v !== null),
            'goals' => $m->employee?->gateway_id ? array_filter([
                'employee_id' => $m->employee->gateway_id,
                'title' => $m->title,
                'description' => $m->description,
                'progress' => (float) ($m->updates()->latest('id')->value('progress_percent') ?? ($m->status === 'completed' ? 100 : 0)),
                'weight' => $m->weight === null ? null : (int) round((float) $m->weight),
                'status' => $title($m->status),
                'due_date' => $m->due_date?->toDateString(),
            ], fn ($v) => $v !== null) : null,
            'reviews' => $m->employee?->gateway_id ? array_filter([
                'employee_id' => $m->employee->gateway_id,
                'cycle_name' => $m->cycle?->name ?? 'Performance review',
                'score' => $m->overall_score === null ? null : (float) $m->overall_score,
                'status' => $title($m->status),
                'comments' => $m->summary,
            ], fn ($v) => $v !== null) : null,
            'recognitions' => $m->toEmployee?->gateway_id ? array_filter([
                'recipient_employee_id' => $m->toEmployee->gateway_id,
                'sender_employee_id' => $m->fromEmployee?->gateway_id,
                'category' => $m->category?->name,
                'message' => $m->description ?: ($m->title ?: 'Recognition'),
            ], fn ($v) => $v !== null) : null,
        };
    }

    private function save($model, array $values): string
    {
        $created = ! $model->exists;
        $model->forceFill($values)->save();

        return $created ? 'created' : 'updated';
    }

    /** Out of time: note it once and stop the step; the next sync continues (every step is idempotent). */
    private function outOfTime(array &$result): bool
    {
        if (microtime(true) < $this->deadline) {
            return false;
        }
        $result['stopped'] = true;
        $result['errors'][] = 'Stopped to stay within the time limit; the next sync continues from here.';

        return true;
    }

    private function departmentId(array $row): ?int
    {
        $gatewayId = (string) $this->pick($row, ['department_id', 'departmentId', 'department.id'], '');
        $code = Str::lower((string) $this->pick($row, ['department_code', 'departmentCode', 'department.code'], ''));
        $key = $gatewayId.'|'.$code;

        // Only found ids are remembered, so a department created later in the run is still looked up.
        return $this->departmentIds[$key] ??= (Department::withArchived()->where('gateway_id', $gatewayId)->value('id')
            ?? ($code !== '' ? Department::withArchived()->whereRaw('lower(code) = ?', [$code])->value('id') : null));
    }

    private function positionId(array $row): ?int
    {
        $gatewayId = (string) $this->pick($row, ['position_id', 'positionId', 'position.id'], '');

        return $this->positionIds[$gatewayId] ??= JobPosition::withArchived()->where('gateway_id', $gatewayId)->value('id');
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

    private function date($value): ?string
    {
        try {
            return $value ? Carbon::parse($value)->timezone(config('app.business_timezone', 'Asia/Manila'))->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
