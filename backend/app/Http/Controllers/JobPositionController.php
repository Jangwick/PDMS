<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Services\PositionFitService;
use Illuminate\Http\Request;

class JobPositionController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = JobPosition::class;

    public function index(Request $request)
    {
        $query = JobPosition::with(['department', 'employees']);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->input('is_active'));
        }

        $query = $this->applyArchivedFilter($query, $request);

        // In the company's own order; the list used to come back in whatever order the database kept the rows.
        $query->orderBy('sort_order')->orderBy('title');

        return response()->json($query->paginate(min(max((int) $request->input('per_page', 20), 1), 100)));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'title' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:job_positions,code',
            'description' => 'nullable|string',
            'level' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'headcount' => 'sometimes|integer|min:0',
            'vacancies' => 'sometimes|integer|min:0',
            'vacant_since' => 'nullable|date',
            'education_requirement' => 'nullable|string|max:255',
            'experience_years_required' => 'nullable|integer|min:0',
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;

        $position = JobPosition::create($validated);

        return response()->json($position->load(['department', 'employees']), 201);
    }

    public function show(JobPosition $jobPosition)
    {
        return response()->json($jobPosition->load(['department', 'employees.user']));
    }

    public function update(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'department_id' => 'sometimes|exists:departments,id',
            'title' => 'sometimes|string|max:255',
            'code' => 'sometimes|string|max:50|unique:job_positions,code,'.$jobPosition->id,
            'description' => 'nullable|string',
            'level' => 'nullable|string|max:50',
            'is_active' => 'sometimes|boolean',
            'headcount' => 'sometimes|integer|min:0',
            'vacancies' => 'sometimes|integer|min:0',
            'vacant_since' => 'nullable|date',
            'education_requirement' => 'nullable|string|max:255',
            'experience_years_required' => 'nullable|integer|min:0',
        ]);

        $jobPosition->update($validated);

        return response()->json($jobPosition->load(['department', 'employees']));
    }

    /**
     * Panel item 8: positions with open seats plus their qualification list.
     * Route is registered before the {job_position} show binding so the
     * literal 'vacant' segment is not eaten by it.
     */
    public function vacant(Request $request)
    {
        $positions = JobPosition::with([
            'department',
            'qualifications.competency:id,name',
            'qualifications.skill:id,name',
            'qualifications.training:id,title',
        ])
            ->where('vacancies', '>', 0)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        return response()->json($positions);
    }

    /**
     * Every active employee scored against the position's qualifications
     * (PositionFitService), best fit first. Admin-only: the fit breakdown
     * reveals what other employees hold or lack.
     */
    public function qualifiedEmployees(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $employees = Employee::with('user')->where('status', 'active')->get();
        $scores = app(PositionFitService::class)->forEmployees($jobPosition, $employees);

        $candidates = $employees->map(fn (Employee $employee) => [
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->user?->name,
                'job_position_id' => $employee->job_position_id,
            ],
            'fit' => $scores[$employee->id],
        ])->sortByDesc('fit.fit_percent')->values();

        return response()->json([
            'position' => $jobPosition->only([
                'id', 'title', 'code', 'department_id', 'headcount', 'vacancies',
                'vacant_since', 'education_requirement', 'experience_years_required', 'is_vacant',
            ]),
            'candidates' => $candidates,
            'summary' => [
                'total' => $candidates->count(),
                'meets_requirements' => $candidates->filter(fn ($c) => $c['fit']['required_met'] === $c['fit']['required_total'])->count(),
                'fully_qualified' => $candidates->filter(fn ($c) => $c['fit']['required_met'] === $c['fit']['required_total'] && $c['fit']['fit_percent'] >= 100)->count(),
                'has_manual_checks' => $candidates->where('fit.manual_checks', '>', 0)->count(),
            ],
        ]);
    }

    /**
     * Add an employee to the succession pool for this position, opening an
     * active succession position when none exists. Urgency comes from how
     * long the seat has been empty (>90 days critical, >30 high, else medium).
     * Idempotent: a repeat call returns the existing candidate with 200.
     */
    public function addSuccessorCandidate(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
        ]);

        // `exists` ignores the archive scope; an archived or inactive employee
        // cannot be a candidate.
        $employee = Employee::withArchived()->findOrFail($validated['employee_id']);
        abort_if($employee->isArchived() || $employee->status !== 'active', 422, 'Employee is not active.');

        $daysVacant = $jobPosition->vacant_since ? max(0, (int) $jobPosition->vacant_since->diffInDays(now())) : 0;
        $urgency = $daysVacant > 90 ? 'critical' : ($daysVacant > 30 ? 'high' : 'medium');

        $successionPosition = SuccessionPosition::firstOrCreate(
            ['job_position_id' => $jobPosition->id, 'status' => 'active'],
            [
                'urgency' => $urgency,
                'is_critical' => $urgency === 'critical',
                'notes' => 'Opened from the Vacancies tab.',
            ]
        );

        // The unique key covers archived rows too: a removed candidate is
        // restored back into the pool instead of hitting a unique violation.
        $candidate = SuccessorPool::withArchived()
            ->where('succession_position_id', $successionPosition->id)
            ->where('employee_id', $employee->id)
            ->first();

        $created = false;
        if ($candidate?->isArchived()) {
            $candidate->restore();
            $candidate->forceFill(['status' => 'active', 'added_by' => $request->user()->id])->save();
        } elseif (! $candidate) {
            $candidate = SuccessorPool::create([
                'succession_position_id' => $successionPosition->id,
                'employee_id' => $employee->id,
                'readiness_level' => 'not_ready',
                'status' => 'active',
                'added_by' => $request->user()->id,
            ]);
            $created = true;
        }

        return response()->json([
            'message' => $created ? 'Candidate added to the succession pool.' : 'Candidate already in the pool.',
            'succession_position' => $successionPosition->load('jobPosition'),
            'candidate' => $candidate->load(['employee.user', 'addedBy']),
        ], $created ? 201 : 200);
    }
}
