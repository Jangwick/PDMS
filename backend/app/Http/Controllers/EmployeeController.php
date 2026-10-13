<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Employee;
use App\Models\Recognition;
use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Employee::class;

    public function index(Request $request)
    {
        $query = $this->filteredQuery($request)
            ->with(['user.roles', 'department', 'jobPosition'])
            ->orderBy('employee_code');

        $employees = $query->paginate(min((int) $request->input('per_page', 20), 100));

        // A Trainer only needs a name list (attendance marking and grading):
        // identity fields, nothing else about the person.
        if ($this->isTrainer($request)) {
            return response()->json($employees->through(fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->user?->name,
            ]));
        }

        $statusCounts = Employee::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return response()->json([
            ...$employees->toArray(),
            'summary' => [
                'total' => (int) $statusCounts->sum(),
                'active' => (int) ($statusCounts['active'] ?? 0),
                'inactive' => (int) ($statusCounts['inactive'] ?? 0),
                'terminated' => (int) ($statusCounts['terminated'] ?? 0),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            // Admin-set passwords are temporary; the same policy, no confirmation field.
            'password' => PasswordPolicy::rule($request->only('name', 'email'), confirmed: false),
            'role' => 'nullable|string|in:Employee,Admin',
            'department_id' => 'required|exists:departments,id',
            'job_position_id' => 'required|exists:job_positions,id',
            'employee_code' => 'required|string|max:50|unique:employees,employee_code',
            'hire_date' => 'required|date',
            'status' => 'nullable|string|in:active,inactive,terminated',
        ]);

        $employee = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $role = $validated['role'] ?? 'Employee';
            $user->assignRole($role);

            return Employee::create([
                'user_id' => $user->id,
                'department_id' => $validated['department_id'],
                'job_position_id' => $validated['job_position_id'],
                'employee_code' => $validated['employee_code'],
                'hire_date' => $validated['hire_date'],
                'status' => $validated['status'] ?? 'active',
            ]);
        });

        return response()->json($employee->load(['user.roles', 'department', 'jobPosition']), 201);
    }

    public function show(Request $request, Employee $employee)
    {
        // Trainers get the name list only; a profile belongs to its owner and Admins.
        abort_if($this->isTrainer($request) && $employee->id !== $this->ownEmployeeId($request), 403, 'You can only access your own records.');

        $relations = ['user.roles', 'department', 'jobPosition'];

        // A colleague's profile is directory information; assessments are for the employee and Admins.
        if ($this->isAdmin($request) || $employee->id === $this->ownEmployeeId($request)) {
            $relations[] = 'competencies.competency.category';
            $relations[] = 'skills.skill';
        }

        return response()->json([
            ...$employee->load($relations)->toArray(),
            // Badges and recognition are public praise: every colleague may see them.
            'awards' => Recognition::where('to_employee_id', $employee->id)
                ->where('status', 'approved')
                ->with(['badge:id,name,icon', 'category:id,name'])
                ->latest('recognized_at')
                ->limit(50)
                ->get(['id', 'badge_id', 'recognition_category_id', 'title', 'description', 'points', 'recognized_at']),
        ]);
    }

    public function update(Request $request, Employee $employee)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,'.$employee->user_id,
            'password' => PasswordPolicy::rule($employee->user, required: false, confirmed: false),
            'role' => 'nullable|string|in:Employee,Admin',
            'department_id' => 'sometimes|exists:departments,id',
            'job_position_id' => 'sometimes|exists:job_positions,id',
            'employee_code' => 'sometimes|string|max:50|unique:employees,employee_code,'.$employee->id,
            'hire_date' => 'sometimes|date',
            'status' => 'nullable|string|in:active,inactive,terminated',
        ]);

        DB::transaction(function () use ($validated, $employee) {
            $userData = [];
            if (isset($validated['name'])) {
                $userData['name'] = $validated['name'];
            }
            if (isset($validated['email'])) {
                $userData['email'] = $validated['email'];
            }
            if (! empty($validated['password'])) {
                $userData['password'] = Hash::make($validated['password']);
                $userData['password_changed_at'] = now();
            }
            if ($userData) {
                $employee->user->update($userData);
                if (! empty($validated['password'])) {
                    PasswordPolicy::record($employee->user);
                    // A password someone else set signs the account's sessions out.
                    // Per-model deletes: the token cache is only busted by the deleted event.
                    $employee->user->tokens->each->delete();
                }
            }

            if (isset($validated['role'])) {
                $employee->user->syncRoles([$validated['role']]);
            }

            $employeeData = collect($validated)
                ->only(['department_id', 'job_position_id', 'employee_code', 'hire_date', 'status'])
                ->toArray();

            if ($employeeData) {
                $employee->update($employeeData);
            }
        });

        return response()->json($employee->fresh()->load(['user.roles', 'department', 'jobPosition']));
    }

    public function bulkStatus(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_ids' => 'required|array|min:1|max:100',
            'employee_ids.*' => 'integer|distinct|exists:employees,id',
            'status' => 'required|string|in:active,inactive,terminated',
        ]);

        $updated = DB::transaction(fn () => Employee::whereKey($validated['employee_ids'])
            ->update(['status' => $validated['status']]));

        return response()->json([
            'message' => $updated.' employee records updated.',
            'updated' => $updated,
        ]);
    }

    public function export(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $employees = $this->filteredQuery($request)
            ->with(['user.roles', 'department', 'jobPosition'])
            ->orderBy('employee_code')
            ->get();

        return response()->streamDownload(function () use ($employees) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Employee Code', 'Name', 'Email', 'Role', 'Department', 'Position', 'Hire Date', 'Status']);

            foreach ($employees as $employee) {
                fputcsv($stream, [
                    $this->csvCell($employee->employee_code),
                    $this->csvCell($employee->user?->name),
                    $this->csvCell($employee->user?->email),
                    $this->csvCell($employee->user?->roles?->first()?->name),
                    $this->csvCell($employee->department?->name),
                    $this->csvCell($employee->jobPosition?->title),
                    $employee->hire_date?->format('Y-m-d'),
                    $this->csvCell($employee->status),
                ]);
            }

            fclose($stream);
        }, 'employees-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function filteredQuery(Request $request): Builder
    {
        $query = Employee::query();

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('job_position_id')) {
            $query->where('job_position_id', $request->integer('job_position_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim($request->string('search'))).'%';
            $query->where(function (Builder $employeeQuery) use ($search) {
                $employeeQuery->whereRaw('LOWER(employee_code) LIKE ?', [$search])
                    ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                        $userQuery->whereRaw('LOWER(name) LIKE ?', [$search])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
                    });
            });
        }

        return $this->applyArchivedFilter($query, $request);
    }

    private function csvCell(mixed $value): string
    {
        $cell = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}
