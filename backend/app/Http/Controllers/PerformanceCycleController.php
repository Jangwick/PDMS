<?php

namespace App\Http\Controllers;

use App\Models\PerformanceCycle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PerformanceCycleController extends Controller
{
    public function index(Request $request)
    {
        $baseQuery = PerformanceCycle::query();

        $listQuery = clone $baseQuery;

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->whereRaw('LOWER(name) LIKE ?', [$search]);
        }

        $summary = $this->summary($baseQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $cycles = $listQuery->with('creator')->latest()->paginate($perPage);

        return response()->json([
            ...$cycles->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'nullable|string|in:planning,active,closed',
        ]);

        $validated['status'] = $validated['status'] ?? 'planning';
        $validated['created_by'] = Auth::id();

        $cycle = PerformanceCycle::create($validated);

        return response()->json($cycle->load('creator'), 201);
    }

    public function show(Request $request, PerformanceCycle $performanceCycle)
    {
        return response()->json($performanceCycle->load([
            'creator',
            'reviews' => $this->ownRows($request),
            'reviews.employee.user',
            'reviews.manager',
        ]));
    }

    public function update(Request $request, PerformanceCycle $performanceCycle)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after_or_equal:start_date',
            'status' => 'nullable|string|in:planning,active,closed',
        ]);

        $performanceCycle->update($validated);

        return response()->json($performanceCycle->load('creator'));
    }

    public function destroy(Request $request, PerformanceCycle $performanceCycle)
    {
        $this->requireManagerOrHigher($request);

        $performanceCycle->delete();

        return response()->json(['message' => 'Performance cycle deleted successfully.']);
    }

    private function summary(Builder $query): array
    {
        $counts = $query
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'total' => (int) $counts->sum(),
            'planning' => (int) ($counts['planning'] ?? 0),
            'active' => (int) ($counts['active'] ?? 0),
            'closed' => (int) ($counts['closed'] ?? 0),
        ];
    }
}
