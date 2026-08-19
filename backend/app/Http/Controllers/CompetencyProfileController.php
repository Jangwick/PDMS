<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeCompetency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompetencyProfileController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $listQuery = EmployeeCompetency::query();

        if (! $user->hasAnyRole(['Manager', 'HR Admin', 'System Admin'])) {
            $employeeId = $user->employee?->id;
            if ($employeeId) {
                $listQuery->where('employee_id', $employeeId);
            }
        }

        if ($request->filled('employee_id')) {
            $listQuery->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('competency_id')) {
            $listQuery->where('competency_id', $request->input('competency_id'));
        }

        if ($request->filled('proficiency_level')) {
            $listQuery->where('proficiency_level', $request->input('proficiency_level'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('competency', fn (Builder $competency) => $competency->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('competency.category', fn (Builder $category) => $category->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $profiles = $listQuery->with(['employee.user', 'competency.category', 'assessor'])->latest('assessed_at')->paginate($perPage);

        return response()->json([
            ...$profiles->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'competency_id' => 'required|exists:competencies,id',
            'proficiency_level' => 'required|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $validated['assessed_by'] = Auth::id();

        $competency = EmployeeCompetency::create($validated);

        return response()->json($competency->load(['employee.user', 'competency.category', 'assessor']), 201);
    }

    public function show(EmployeeCompetency $competencyProfile)
    {
        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    public function update(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'proficiency_level' => 'sometimes|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        if (! empty($validated)) {
            $validated['assessed_by'] = Auth::id();
        }

        $competencyProfile->update($validated);

        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    public function destroy(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireManagerOrHigher($request);

        $competencyProfile->delete();

        return response()->json(['message' => 'Competency profile entry deleted successfully.']);
    }

    public function forEmployee(Request $request, Employee $employee)
    {
        $competencies = $employee->competencies()->with(['competency.category', 'assessor'])->paginate(20);

        return response()->json($competencies);
    }

    private function summary(Builder $query): array
    {
        $counts = (clone $query)
            ->selectRaw('proficiency_level, count(*) as aggregate')
            ->groupBy('proficiency_level')
            ->pluck('aggregate', 'proficiency_level');

        return [
            'total' => (int) $counts->sum(),
            'level_1' => (int) ($counts[1] ?? 0),
            'level_2' => (int) ($counts[2] ?? 0),
            'level_3' => (int) ($counts[3] ?? 0),
            'level_4' => (int) ($counts[4] ?? 0),
            'level_5' => (int) ($counts[5] ?? 0),
            'average' => round((float) (clone $query)->avg('proficiency_level'), 2),
        ];
    }
}
