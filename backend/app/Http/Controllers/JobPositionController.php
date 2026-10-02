<?php

namespace App\Http\Controllers;

use App\Models\JobPosition;
use Illuminate\Http\Request;

class JobPositionController extends Controller
{
    public function index(Request $request)
    {
        $query = JobPosition::with(['department', 'employees']);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->input('is_active'));
        }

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
        ]);

        $jobPosition->update($validated);

        return response()->json($jobPosition->load(['department', 'employees']));
    }

    public function destroy(Request $request, JobPosition $jobPosition)
    {
        $this->requireManagerOrHigher($request);

        $jobPosition->delete();

        return response()->json(['message' => 'Job position deleted successfully.']);
    }
}
