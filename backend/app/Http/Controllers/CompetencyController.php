<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Competency;
use App\Models\CompetencyCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CompetencyController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Competency::class;

    public function index(Request $request)
    {
        $listQuery = Competency::query()->whereHas('category');

        if ($request->filled('competency_category_id')) {
            $listQuery->where('competency_category_id', $request->input('competency_category_id'));
        }

        if ($request->filled('is_active')) {
            $isActive = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $listQuery->where('is_active', $isActive);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereHas('category', fn (Builder $category) => $category->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $competencies = $this->applyArchivedFilter($listQuery, $request)->with('category')->latest()->paginate($perPage);

        return response()->json([
            ...$competencies->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_category_id' => 'required|exists:competency_categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'proficiency_levels' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        abort_if(
            CompetencyCategory::withArchived()->findOrFail($validated['competency_category_id'])->isArchived(),
            422,
            'This category is archived.'
        );

        $validated['is_active'] = $validated['is_active'] ?? true;

        $competency = Competency::create($validated);

        return response()->json($competency->load('category'), 201);
    }

    public function show(Request $request, Competency $competency)
    {
        return response()->json($competency->load(['category', 'employeeCompetencies' => $this->ownRows($request), 'employeeCompetencies.employee']));
    }

    public function update(Request $request, Competency $competency)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_category_id' => 'sometimes|exists:competency_categories,id',
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'proficiency_levels' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
        ]);

        if (isset($validated['competency_category_id'])) {
            abort_if(
                CompetencyCategory::withArchived()->findOrFail($validated['competency_category_id'])->isArchived(),
                422,
                'This category is archived.'
            );
        }

        $competency->update($validated);

        return response()->json($competency->load('category'));
    }

    private function summary(Builder $query): array
    {
        return [
            'total' => (int) (clone $query)->count(),
            'active' => (int) (clone $query)->where('is_active', true)->count(),
            'inactive' => (int) (clone $query)->where('is_active', false)->count(),
        ];
    }
}
