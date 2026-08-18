<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    public function index(Request $request)
    {
        $query = Goal::with(['employee', 'manager', 'assignees', 'updates']);

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'employee_id' => 'required|exists:employees,id',
            'status' => 'nullable|string|in:draft,active,completed,cancelled',
            'due_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:100',
        ]);

        $validated['manager_id'] = Auth::id();
        $validated['created_by'] = Auth::id();

        $goal = Goal::create($validated);

        return response()->json($goal->load(['employee', 'manager']), 201);
    }

    public function show(Goal $goal)
    {
        return response()->json($goal->load(['employee', 'manager', 'assignees.employee', 'updates.employee']));
    }

    public function update(Request $request, Goal $goal)
    {
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'employee_id' => 'sometimes|exists:employees,id',
            'status' => 'nullable|string|in:draft,active,completed,cancelled',
            'due_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:100',
        ]);

        $goal->update($validated);

        return response()->json($goal->load(['employee', 'manager', 'assignees.employee', 'updates.employee']));
    }

    public function destroy(Goal $goal)
    {
        $goal->delete();

        return response()->json(['message' => 'Goal deleted successfully.']);
    }

    public function addUpdate(Request $request, Goal $goal)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'progress_percent' => 'required|numeric|min:0|max:100',
            'note' => 'nullable|string',
        ]);

        $update = $goal->updates()->create($validated);

        if ($request->input('progress_percent') == 100) {
            $goal->update(['status' => 'completed']);
        }

        return response()->json($update, 201);
    }
}
