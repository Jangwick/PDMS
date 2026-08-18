<?php

namespace App\Http\Controllers;

use App\Models\RecognitionCategory;
use Illuminate\Http\Request;

class RecognitionCategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = RecognitionCategory::withCount('recognitions');

        if ($request->has('name')) {
            $query->where('name', 'like', '%' . $request->input('name') . '%');
        }

        return response()->json($query->paginate(50));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $category = RecognitionCategory::create($validated);

        return response()->json($category, 201);
    }

    public function show(RecognitionCategory $recognitionCategory)
    {
        return response()->json($recognitionCategory->loadCount('recognitions'));
    }

    public function update(Request $request, RecognitionCategory $recognitionCategory)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $recognitionCategory->update($validated);

        return response()->json($recognitionCategory);
    }

    public function destroy(Request $request, RecognitionCategory $recognitionCategory)
    {
        $this->requireManagerOrHigher($request);

        $recognitionCategory->delete();

        return response()->json(['message' => 'Recognition category deleted successfully.']);
    }
}
