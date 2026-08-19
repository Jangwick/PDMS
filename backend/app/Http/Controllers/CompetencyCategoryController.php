<?php

namespace App\Http\Controllers;

use App\Models\CompetencyCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CompetencyCategoryController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = CompetencyCategory::query();

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search]);
            });
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $categories = $listQuery->withCount('competencies')->latest()->paginate($perPage);

        return response()->json([
            ...$categories->toArray(),
            'summary' => [
                'total' => (int) CompetencyCategory::count(),
                'with_competencies' => (int) CompetencyCategory::has('competencies')->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $category = CompetencyCategory::create($validated);

        return response()->json($category->load('competencies'), 201);
    }

    public function show(CompetencyCategory $competencyCategory)
    {
        return response()->json($competencyCategory->load('competencies'));
    }

    public function update(Request $request, CompetencyCategory $competencyCategory)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
        ]);

        $competencyCategory->update($validated);

        return response()->json($competencyCategory->load('competencies'));
    }

    public function destroy(Request $request, CompetencyCategory $competencyCategory)
    {
        $this->requireManagerOrHigher($request);

        if ($competencyCategory->competencies()->exists()) {
            return response()->json([
                'message' => 'Cannot delete category because it contains competencies.',
            ], 422);
        }

        $competencyCategory->delete();

        return response()->json(['message' => 'Competency category deleted successfully.']);
    }
}
