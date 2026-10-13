<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\CareerDevelopmentPlan;
use Illuminate\Http\Request;

class CareerPlanController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = CareerDevelopmentPlan::class;

    public function index(Request $request)
    {
        // Plans go with their employee.
        $query = CareerDevelopmentPlan::with(['employee', 'targetPosition'])
            ->whereHas('employee')
            ->tap($this->ownRows($request));
        $query = $this->applyArchivedFilter($query, $request);

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $plan = CareerDevelopmentPlan::create($request->validate($this->rules(creating: true)));

        return response()->json($plan->refresh()->load(['employee', 'targetPosition']), 201);
    }

    public function show(Request $request, CareerDevelopmentPlan $careerPlan)
    {
        $this->requireAdminOrOwner($request, $careerPlan->employee_id);

        return response()->json($careerPlan->load(['employee', 'targetPosition']));
    }

    public function update(Request $request, CareerDevelopmentPlan $careerPlan)
    {
        $this->requireManagerOrHigher($request);

        $careerPlan->update($request->validate($this->rules(creating: false)));

        return response()->json($careerPlan->load(['employee', 'targetPosition']));
    }

    /** The fields the career_development_plans table actually has. */
    private function rules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'employee_id' => "{$required}|exists:employees,id",
            'title' => "{$required}|string|max:255",
            'objectives' => 'nullable|string',
            'target_job_position_id' => 'nullable|exists:job_positions,id',
            'status' => 'sometimes|in:active,completed,cancelled',
            'progress' => 'sometimes|integer|min:0|max:100',
        ];
    }
}
