<?php

namespace App\Http\Controllers;

use App\Models\CompetencyCategory;
use Illuminate\Http\Request;

class CompetencyCategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = CompetencyCategory::with('competencies');

        if ($request->has('name')) {
            $query->where('name', 'like', '%'.$request->input('name').'%');
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $category = CompetencyCategory::create($validated);

        return response()->json($category->load('competencies'), 201);
    }

    public function show(CompetencyCategory $competencyCategory)
    {
        return response()->json($competencyCategory->load('competencies'));
    }

    public function update(Request $request, CompetencyCategory $competencyCategory)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
        ]);

        $competencyCategory->update($validated);

        return response()->json($competencyCategory->load('competencies'));
    }

    public function destroy(Request $request, CompetencyCategory $competencyCategory)
    {
        $this->requireManagerOrHigher($request);

        $competencyCategory->delete();

        return response()->json(['message' => 'Competency category deleted successfully.']);
    }
}
