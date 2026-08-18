<?php

namespace App\Http\Controllers;

use App\Models\CareerDevelopmentPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CareerPlanController extends Controller
{
    public function index(Request $request)
    {
        $query = CareerDevelopmentPlan::with(['employee', 'creator']);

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

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|string|in:draft,active,completed,on_hold',
            'start_date' => 'nullable|date',
            'target_date' => 'nullable|date',
            'milestones' => 'nullable|array',
        ]);

        $validated['created_by'] = Auth::id();

        $validated['status'] = $validated['status'] ?? 'draft';

        $plan = CareerDevelopmentPlan::create($validated);

        return response()->json($plan->load(['employee', 'creator']), 201);
    }

    public function show(CareerDevelopmentPlan $careerPlan)
    {
        return response()->json($careerPlan->load(['employee', 'creator']));
    }

    public function update(Request $request, CareerDevelopmentPlan $careerPlan)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'sometimes|exists:employees,id',
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|string|in:draft,active,completed,on_hold',
            'start_date' => 'nullable|date',
            'target_date' => 'nullable|date',
            'milestones' => 'nullable|array',
        ]);

        $careerPlan->update($validated);

        return response()->json($careerPlan->load(['employee', 'creator']));
    }

    public function destroy(Request $request, CareerDevelopmentPlan $careerPlan)
    {
        $this->requireManagerOrHigher($request);

        $careerPlan->delete();

        return response()->json(['message' => 'Career development plan deleted successfully.']);
    }
}
