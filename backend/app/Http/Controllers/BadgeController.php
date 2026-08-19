<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = Badge::query();

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(criteria) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $badges = $listQuery->with('recognitions')
            ->withCount('recognitions')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$badges->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'criteria' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $badge = Badge::create($validated);

        return response()->json($badge->load('recognitions'), 201);
    }

    public function show(Badge $badge)
    {
        return response()->json($badge->load('recognitions'));
    }

    public function update(Request $request, Badge $badge)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'criteria' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $badge->update($validated);

        return response()->json($badge->load('recognitions'));
    }

    public function destroy(Request $request, Badge $badge)
    {
        $this->requireManagerOrHigher($request);

        $badge->delete();

        return response()->json(['message' => 'Badge deleted successfully.']);
    }

    private function summary(Builder $query): array
    {
        $points = (int) (clone $query)->sum('points');

        return [
            'total' => (int) (clone $query)->count(),
            'awarded' => (int) (clone $query)->withCount('recognitions')->get()->sum('recognitions_count'),
            'total_points' => $points,
        ];
    }
}
