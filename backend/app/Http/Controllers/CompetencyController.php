<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Competency;
use App\Models\CompetencyCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        $competencies = $this->applyArchivedFilter($listQuery, $request)->with(['category', 'levelCriteria'])->latest()->paginate($perPage);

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
            'criteria' => 'nullable|array',
            'criteria.*.level' => 'required|integer|min:1|max:5',
            'criteria.*.label' => 'required|string|max:255',
            'criteria.*.criteria' => 'nullable|string',
            'criteria.*.evidence_examples' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        abort_if(
            CompetencyCategory::withArchived()->findOrFail($validated['competency_category_id'])->isArchived(),
            422,
            'This category is archived.'
        );

        $validated['is_active'] = $validated['is_active'] ?? true;
        $criteria = $validated['criteria'] ?? null;
        unset($validated['criteria']);

        // Create, criteria sync and the activation check succeed or fail together.
        $competency = DB::transaction(function () use ($validated, $criteria) {
            $competency = Competency::create($validated);
            $this->syncCriteria($competency, $criteria);
            $this->requireCompleteCriteriaIfActive($competency);

            return $competency;
        });

        return response()->json($competency->load(['category', 'levelCriteria']), 201);
    }

    public function show(Request $request, Competency $competency)
    {
        return response()->json($competency->load(['category', 'levelCriteria', 'employeeCompetencies' => $this->ownRows($request), 'employeeCompetencies.employee']));
    }

    public function update(Request $request, Competency $competency)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_category_id' => 'sometimes|exists:competency_categories,id',
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'criteria' => 'nullable|array',
            'criteria.*.level' => 'required|integer|min:1|max:5',
            'criteria.*.label' => 'required|string|max:255',
            'criteria.*.criteria' => 'nullable|string',
            'criteria.*.evidence_examples' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
        ]);

        if (isset($validated['competency_category_id'])) {
            abort_if(
                CompetencyCategory::withArchived()->findOrFail($validated['competency_category_id'])->isArchived(),
                422,
                'This category is archived.'
            );
        }

        $criteria = $validated['criteria'] ?? null;
        unset($validated['criteria']);

        DB::transaction(function () use ($competency, $validated, $criteria) {
            $competency->update($validated);
            $this->syncCriteria($competency, $criteria);
            $this->requireCompleteCriteriaIfActive($competency);
        });

        return response()->json($competency->load(['category', 'levelCriteria']));
    }

    /**
     * Write the payload's criteria rows (upserted per level) and keep the
     * legacy proficiency_levels list mirroring their labels in level order.
     */
    private function syncCriteria(Competency $competency, ?array $criteria): void
    {
        if ($criteria === null) {
            return;
        }

        foreach ($criteria as $row) {
            $competency->levelCriteria()->updateOrCreate(
                ['level' => $row['level']],
                [
                    'label' => $row['label'],
                    'criteria' => $row['criteria'] ?? '',
                    'evidence_examples' => $row['evidence_examples'] ?? null,
                ]
            );
        }

        $competency->update(['proficiency_levels' => $competency->levelCriteria()->pluck('label')->all()]);
    }

    /**
     * An active competency needs all five level criteria written: activating
     * is the promise that the whole ladder says something to the assessor.
     */
    private function requireCompleteCriteriaIfActive(Competency $competency): void
    {
        $written = $competency->levelCriteria()
            ->pluck('criteria')
            ->filter(fn ($criteria) => trim((string) $criteria) !== '')
            ->count();

        if ($competency->is_active && $written !== 5) {
            throw ValidationException::withMessages([
                'is_active' => 'All five level criteria are required before a competency can be activated.',
            ]);
        }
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
