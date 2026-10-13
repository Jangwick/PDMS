<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\JobPosition;
use App\Models\PositionQualification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PositionQualificationController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = PositionQualification::class;

    /** Refs eager-loaded so each row's `label` accessor resolves without N+1. */
    private const LOADS = ['competency:id,name', 'skill:id,name', 'training:id,title'];

    /**
     * The position's qualification list, newest structure for the Vacancies
     * tab: every row carries a display `label` (linked name or description).
     */
    public function index(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $query = PositionQualification::where('job_position_id', $jobPosition->id)->with(self::LOADS);
        $query = $this->applyArchivedFilter($query, $request);

        return response()->json($query->orderBy('id')->get());
    }

    public function store(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate($this->rules());
        $validated['job_position_id'] = $jobPosition->id;
        $validated['is_required'] = $validated['is_required'] ?? true;
        $validated['weight'] = $validated['weight'] ?? 1;

        $qualification = PositionQualification::create($validated);

        return response()->json($qualification->load(self::LOADS), 201);
    }

    public function update(Request $request, PositionQualification $positionQualification)
    {
        $this->requireManagerOrHigher($request);

        $positionQualification->update($request->validate($this->rules(sometimes: true)));

        return response()->json($positionQualification->load(self::LOADS));
    }

    /**
     * `exists` ignores the archive scope, so refs are checked with an explicit
     * archived_at IS NULL — an archived competency or skill cannot be pointed at.
     */
    private function rules(bool $sometimes = false): array
    {
        $exists = fn (string $table) => Rule::exists($table, 'id')->whereNull('archived_at');
        // On update an absent field is skipped and an explicit null clears it.
        $opt = $sometimes ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'type' => ($sometimes ? 'sometimes|' : '').'required|in:'.implode(',', PositionQualification::TYPES),
            'competency_id' => [...$opt, 'integer', $exists('competencies'), 'required_if:type,competency'],
            'skill_id' => [...$opt, 'integer', $exists('skills'), 'required_if:type,skill'],
            'training_id' => [...$opt, 'integer', $exists('trainings'), 'required_if:type,training'],
            // 1-5 for competency/skill levels; for experience it is the years required.
            'min_level' => [...$opt, 'integer', 'min:1', 'max:5', 'required_if:type,competency,skill'],
            'description' => [...$opt, 'string', 'max:255', 'required_if:type,education,other'],
            'is_required' => [...$opt, 'boolean'],
            'weight' => [...$opt, 'integer', 'min:1', 'max:5'],
        ];
    }
}
