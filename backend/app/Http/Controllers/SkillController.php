<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Competency;
use App\Models\Skill;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Skill::class;

    public function index(Request $request)
    {
        // A skill under an archived competency has no renderable parent.
        $query = Skill::with('competency')->whereHas('competency');

        if ($request->filled('competency_id')) {
            $query->where('competency_id', $request->input('competency_id'));
        }

        if ($request->filled('is_active')) {
            $isActive = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$search]);
        }

        $query = $this->applyArchivedFilter($query, $request);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json($query->orderBy('name')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_id' => 'required|exists:competencies,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        abort_if(
            Competency::withArchived()->findOrFail($validated['competency_id'])->isArchived(),
            422,
            'This competency is archived.'
        );

        $validated['is_active'] = $validated['is_active'] ?? true;

        $skill = Skill::create($validated);

        return response()->json($skill->load('competency'), 201);
    }

    public function show(Skill $skill)
    {
        return response()->json($skill->load('competency'));
    }

    public function update(Request $request, Skill $skill)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_id' => 'sometimes|exists:competencies,id',
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
        ]);

        if (isset($validated['competency_id'])) {
            abort_if(
                Competency::withArchived()->findOrFail($validated['competency_id'])->isArchived(),
                422,
                'This competency is archived.'
            );
        }

        $skill->update($validated);

        return response()->json($skill->load('competency'));
    }
}
