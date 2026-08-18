<?php

namespace App\Http\Controllers;

use App\Models\Competency;
use Illuminate\Http\Request;

class CompetencyController extends Controller
{
    public function index(Request $request)
    {
        $query = Competency::with('category');

        if ($request->has('competency_category_id')) {
            $query->where('competency_category_id', $request->input('competency_category_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->input('is_active'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_category_id' => 'required|exists:competency_categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'proficiency_levels' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = $validated['is_active'] ?? true;

        $competency = Competency::create($validated);

        return response()->json($competency->load('category'), 201);
    }

    public function show(Competency $competency)
    {
        return response()->json($competency->load(['category', 'employeeCompetencies.employee']));
    }

    public function update(Request $request, Competency $competency)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'competency_category_id' => 'sometimes|exists:competency_categories,id',
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'proficiency_levels' => 'nullable|array',
            'is_active' => 'sometimes|boolean',
        ]);

        $competency->update($validated);

        return response()->json($competency->load('category'));
    }

    public function destroy(Request $request, Competency $competency)
    {
        $this->requireManagerOrHigher($request);

        $competency->delete();

        return response()->json(['message' => 'Competency deleted successfully.']);
    }
}
