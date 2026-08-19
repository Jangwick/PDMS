<?php

namespace App\Http\Controllers;

use App\Models\RecognitionCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class RecognitionCategoryController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = RecognitionCategory::query();

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $categories = $listQuery->withCount('recognitions')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$categories->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $category = RecognitionCategory::create($validated);

        return response()->json($category, 201);
    }

    public function show(RecognitionCategory $recognitionCategory)
    {
        return response()->json($recognitionCategory->loadCount('recognitions'));
    }

    public function update(Request $request, RecognitionCategory $recognitionCategory)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $recognitionCategory->update($validated);

        return response()->json($recognitionCategory);
    }

    public function destroy(Request $request, RecognitionCategory $recognitionCategory)
    {
        $this->requireManagerOrHigher($request);

        $recognitionCategory->delete();

        return response()->json(['message' => 'Recognition category deleted successfully.']);
    }

    private function summary(Builder $query): array
    {
        return [
            'total' => (int) (clone $query)->count(),
            'recognitions' => (int) (clone $query)->withCount('recognitions')->get()->sum('recognitions_count'),
            'total_points' => (int) (clone $query)->sum('points'),
        ];
    }
}
