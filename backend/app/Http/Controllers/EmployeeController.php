<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $query = Employee::with(['user', 'department', 'jobPosition']);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('job_position_id')) {
            $query->where('job_position_id', $request->input('job_position_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('employee_code', 'ilike', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'ilike', "%{$search}%")
                            ->orWhere('email', 'ilike', "%{$search}%");
                    });
            });
        }

        return response()->json($query->paginate($request->input('per_page', 20)));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'nullable|string|in:Employee,Manager,HR Admin',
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

        return response()->json($employee->load(['user', 'department', 'jobPosition']), 201);
    }

    public function show(Employee $employee)
    {
        return response()->json($employee->load(['user', 'department', 'jobPosition', 'competencies.competency']));
    }

    public function update(Request $request, Employee $employee)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,'.$employee->user_id,
            'password' => 'nullable|string|min:8',
            'role' => 'nullable|string|in:Employee,Manager,HR Admin',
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
            }
            if ($userData) {
                $employee->user->update($userData);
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

        return response()->json($employee->fresh()->load(['user', 'department', 'jobPosition']));
    }

    public function destroy(Request $request, Employee $employee)
    {
        $this->requireManagerOrHigher($request);

        $employee->delete();

        return response()->json(['message' => 'Employee deleted successfully.']);
    }
}
