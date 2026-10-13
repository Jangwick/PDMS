<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class EmployeeSkillController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = EmployeeSkill::class;

    public function index(Request $request)
    {
        $query = EmployeeSkill::with(['skill.competency', 'employee.user', 'assessor'])
            ->whereHas('skill')
            ->whereHas('employee')
            ->whereHas('skill.competency');

        // An employee sees only their own skill assessments.
        if (! $this->isAdmin($request)) {
            $query->where('employee_id', $this->ownEmployeeId($request));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('skill_id')) {
            $query->where('skill_id', $request->input('skill_id'));
        }

        if ($request->filled('competency_id')) {
            $query->whereHas('skill', fn (Builder $skill) => $skill->where('competency_id', $request->input('competency_id')));
        }

        $query = $this->applyArchivedFilter($query, $request);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json($query->latest('assessed_at')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'skill_id' => [
                'required',
                'exists:skills,id',
                Rule::unique('employee_skills')->where('employee_id', $request->input('employee_id')),
            ],
            'level' => 'required|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'evidence' => 'required|string|min:10',
        ]);

        abort_if(
            Employee::withArchived()->findOrFail($validated['employee_id'])->isArchived(),
            422,
            'This employee is archived.'
        );
        abort_if(
            Skill::withArchived()->findOrFail($validated['skill_id'])->isArchived(),
            422,
            'This skill is archived.'
        );

        $validated['assessed_by'] = Auth::id();
        $validated['assessed_at'] = $validated['assessed_at'] ?? now();

        $employeeSkill = EmployeeSkill::create($validated);

        return response()->json($employeeSkill->load(['skill.competency', 'employee.user', 'assessor']), 201);
    }

    public function show(Request $request, EmployeeSkill $employeeSkill)
    {
        $this->requireAdminOrOwner($request, $employeeSkill->employee_id);

        return response()->json($employeeSkill->load(['skill.competency', 'employee.user', 'assessor']));
    }

    public function update(Request $request, EmployeeSkill $employeeSkill)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => [
                'sometimes',
                'exists:employees,id',
                Rule::unique('employee_skills')
                    ->where('skill_id', $request->input('skill_id', $employeeSkill->skill_id))
                    ->ignore($employeeSkill->id),
            ],
            'skill_id' => [
                'sometimes',
                'exists:skills,id',
                Rule::unique('employee_skills')
                    ->where('employee_id', $request->input('employee_id', $employeeSkill->employee_id))
                    ->ignore($employeeSkill->id),
            ],
            'level' => 'sometimes|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'evidence' => 'sometimes|string|min:10',
        ]);

        if (isset($validated['employee_id'])) {
            abort_if(
                Employee::withArchived()->findOrFail($validated['employee_id'])->isArchived(),
                422,
                'This employee is archived.'
            );
        }
        if (isset($validated['skill_id'])) {
            abort_if(
                Skill::withArchived()->findOrFail($validated['skill_id'])->isArchived(),
                422,
                'This skill is archived.'
            );
        }

        if (! empty($validated)) {
            $validated['assessed_by'] = Auth::id();
        }

        $employeeSkill->update($validated);

        return response()->json($employeeSkill->load(['skill.competency', 'employee.user', 'assessor']));
    }
}
