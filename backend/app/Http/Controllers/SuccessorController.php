<?php

namespace App\Http\Controllers;

use App\Models\SuccessorPool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SuccessorController extends Controller
{
    public function index(Request $request)
    {
        $query = SuccessorPool::with(['successionPosition.jobPosition', 'employee.user', 'addedBy']);

        if ($request->has('succession_position_id')) {
            $query->where('succession_position_id', $request->input('succession_position_id'));
        }

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'succession_position_id' => 'required|exists:succession_positions,id',
            'employee_id' => 'required|exists:employees,id',
            'readiness_level' => 'nullable|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
        ]);

        $validated['added_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'active';
        $validated['readiness_level'] = $validated['readiness_level'] ?? 'not_ready';

        $successor = SuccessorPool::create($validated);

        return response()->json($successor->load(['successionPosition', 'employee', 'addedBy']), 201);
    }

    public function show(SuccessorPool $successor)
    {
        return response()->json($successor->load(['successionPosition.jobPosition', 'employee', 'addedBy']));
    }

    public function update(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'succession_position_id' => 'sometimes|exists:succession_positions,id',
            'employee_id' => 'sometimes|exists:employees,id',
            'readiness_level' => 'nullable|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
        ]);

        $successor->update($validated);

        return response()->json($successor->load(['successionPosition', 'employee', 'addedBy']));
    }

    public function destroy(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $successor->delete();

        return response()->json(['message' => 'Successor candidate removed successfully.']);
    }

    public function addCandidate(Request $request)
    {
        return $this->store($request);
    }

    public function removeCandidate(Request $request, SuccessorPool $successor)
    {
        return $this->destroy($request, $successor);
    }

    public function updateReadiness(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'readiness_level' => 'required|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
        ]);

        $successor->update($validated);

        return response()->json($successor->load(['successionPosition', 'employee', 'addedBy']));
    }
}
