<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeCompetency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompetencyProfileController extends Controller
{
    public function index(Request $request)
    {
        $query = EmployeeCompetency::with(['employee.user', 'competency.category', 'assessor']);

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('competency_id')) {
            $query->where('competency_id', $request->input('competency_id'));
        }

        return response()->json($query->paginate(20));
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

    /**
     * List all competencies for a specific employee.
     */
    public function forEmployee(Request $request, Employee $employee)
    {
        $competencies = $employee->competencies()->with(['competency.category', 'assessor'])->paginate(20);

        return response()->json($competencies);
    }
}
