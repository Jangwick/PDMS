<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SuccessionPosition;
use App\Services\AiEngineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SuccessionPositionController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = SuccessionPosition::query();

        if ($request->filled('job_position_id')) {
            $listQuery->where('job_position_id', $request->input('job_position_id'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('urgency')) {
            $listQuery->where('urgency', $request->input('urgency'));
        }

        if ($request->filled('is_critical')) {
            $isCritical = filter_var($request->input('is_critical'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isCritical !== null) {
                $listQuery->where('is_critical', $isCritical);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('jobPosition', fn (Builder $jobPosition) => $jobPosition->whereRaw('LOWER(title) LIKE ?', [$search]))
                    ->orWhereRaw('LOWER(notes) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $positions = $listQuery->with(['jobPosition', 'successors' => $this->candidates($request), 'successors.employee.user'])
            ->withCount(['successors' => $this->candidates($request)])
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$positions->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'job_position_id' => 'required|exists:job_positions,id',
            'is_critical' => 'nullable|boolean',
            'status' => 'nullable|string|in:active,closed,filled',
            'urgency' => 'nullable|string|in:low,medium,high,critical',
            'notes' => 'nullable|string',
            'target_date' => 'nullable|date',
        ]);

        $validated['status'] = $validated['status'] ?? 'active';
        $validated['is_critical'] = $validated['is_critical'] ?? false;

        $succession = SuccessionPosition::create($validated);

        return response()->json($succession->load(['jobPosition', 'successors.employee']), 201);
    }

    public function show(Request $request, SuccessionPosition $successionPosition)
    {
        return response()->json($successionPosition->load(['jobPosition', 'successors' => $this->candidates($request), 'successors.employee.user']));
    }

    /**
     * Everyone may see which positions are being planned for. Who is being
     * considered for them is confidential, so only an Admin gets the candidates.
     */
    private function candidates(Request $request): \Closure
    {
        return function ($query) use ($request) {
            if (! $this->isAdmin($request)) {
                $query->whereRaw('1 = 0');
            }
        };
    }

    public function update(Request $request, SuccessionPosition $successionPosition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'job_position_id' => 'sometimes|exists:job_positions,id',
            'is_critical' => 'sometimes|boolean',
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

    private function summary(Builder $query): array
    {
        $statusCounts = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'total' => (int) $statusCounts->sum(),
            'active' => (int) ($statusCounts['active'] ?? 0),
            'filled' => (int) ($statusCounts['filled'] ?? 0),
            'closed' => (int) ($statusCounts['closed'] ?? 0),
            'critical' => (int) (clone $query)->where('is_critical', true)->count(),
            'candidates' => (int) (clone $query)->withCount('successors')->get()->sum('successors_count'),
        ];
    }
}
