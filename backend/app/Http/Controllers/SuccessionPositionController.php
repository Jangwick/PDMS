<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SuccessionPosition;
use App\Services\AiEngineService;
use Illuminate\Http\Request;

class SuccessionPositionController extends Controller
{
    public function index(Request $request)
    {
        $query = SuccessionPosition::with(['jobPosition', 'successors.employee']);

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
            'job_position_id' => 'required|exists:job_positions,id',
            'status' => 'nullable|string|in:active,closed,filled',
            'urgency' => 'nullable|string|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            'target_date' => 'nullable|date',
        ]);

        $validated['status'] = $validated['status'] ?? 'active';

        $succession = SuccessionPosition::create($validated);

        return response()->json($succession->load(['jobPosition', 'successors.employee']), 201);
    }

    public function show(SuccessionPosition $successionPosition)
    {
        return response()->json($successionPosition->load(['jobPosition', 'successors.employee']));
    }

    public function update(Request $request, SuccessionPosition $successionPosition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'job_position_id' => 'sometimes|exists:job_positions,id',
            'status' => 'nullable|string|in:active,closed,filled',
            'urgency' => 'nullable|string|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            'target_date' => 'nullable|date',
        ]);

        $successionPosition->update($validated);

        return response()->json($successionPosition->load(['jobPosition', 'successors.employee']));
    }

    public function destroy(Request $request, SuccessionPosition $successionPosition)
    {
        $this->requireManagerOrHigher($request);

        $successionPosition->delete();

        return response()->json(['message' => 'Succession position deleted successfully.']);
    }

    public function matchCandidates(Request $request, SuccessionPosition $successionPosition)
    {
        $this->requireManagerOrHigher($request);

        $limit = $request->input('limit', 10);
        $service = app(AiEngineService::class);

        $candidates = Employee::with(['user', 'department', 'jobPosition'])
            ->get()
            ->map(function (Employee $employee) use ($service, $successionPosition) {
                return [
                    'employee' => $employee,
                    'match' => $service->successorMatch($employee, $successionPosition->id),
                ];
            })
            ->sortByDesc('match.match_score')
            ->take($limit)
            ->values();

        return response()->json($candidates);
    }
}
