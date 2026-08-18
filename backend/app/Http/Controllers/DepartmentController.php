<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Department::with(['manager', 'positions', 'employees']);

        if ($request->has('is_active')) {
            $query->where('is_active', $request->input('is_active'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:departments,code',
            'description' => 'nullable|string',
            'manager_id' => 'nullable|exists:users,id',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;

        $department = Department::create($validated);

        return response()->json($department->load(['manager', 'positions', 'employees']), 201);
    }

    public function show(Department $department)
    {
        return response()->json($department->load(['manager', 'positions.employees', 'employees.user']));
    }

    public function update(Request $request, Department $department)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'code' => 'sometimes|string|max:50|unique:departments,code,'.$department->id,
            'description' => 'nullable|string',
            'manager_id' => 'nullable|exists:users,id',
            'is_active' => 'sometimes|boolean',
        ]);

        $department->update($validated);

        return response()->json($department->load(['manager', 'positions', 'employees']));
    }

    public function destroy(Request $request, Department $department)
    {
        $this->requireManagerOrHigher($request);

        $department->delete();

        return response()->json(['message' => 'Department deleted successfully.']);
    }
}
