<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;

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

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id|unique:employees,user_id',
            'department_id' => 'required|exists:departments,id',
            'job_position_id' => 'required|exists:job_positions,id',
            'employee_code' => 'required|string|max:50|unique:employees,employee_code',
            'hire_date' => 'required|date',
            'status' => 'nullable|string|in:active,inactive,terminated',
        ]);

        $validated['status'] = $validated['status'] ?? 'active';

        $employee = Employee::create($validated);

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
            'user_id' => 'sometimes|exists:users,id|unique:employees,user_id,'.$employee->id,
            'department_id' => 'sometimes|exists:departments,id',
            'job_position_id' => 'sometimes|exists:job_positions,id',
            'employee_code' => 'sometimes|string|max:50|unique:employees,employee_code,'.$employee->id,
            'hire_date' => 'sometimes|date',
            'status' => 'nullable|string|in:active,inactive,terminated',
        ]);

        $employee->update($validated);

        return response()->json($employee->load(['user', 'department', 'jobPosition']));
    }

    public function destroy(Request $request, Employee $employee)
    {
        $this->requireManagerOrHigher($request);

        $employee->delete();

        return response()->json(['message' => 'Employee deleted successfully.']);
    }
}
