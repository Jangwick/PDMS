<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CourseController extends Controller
{
    public function index(Request $request)
    {
        $query = Course::with(['modules.lessons', 'creator', 'enrollments']);

        if ($request->has('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->has('is_published')) {
            $query->where('is_published', $request->input('is_published'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'thumbnail' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|min:0',
            'is_published' => 'nullable|boolean',
        ]);

        $validated['created_by'] = Auth::id();
        $validated['is_published'] = $validated['is_published'] ?? false;

        $course = Course::create($validated);

        return response()->json($course->load('creator'), 201);
    }

    public function show(Course $course)
    {
        return response()->json($course->load(['modules.lessons', 'creator', 'enrollments.employee']));
    }

    public function update(Request $request, Course $course)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'thumbnail' => 'nullable|string|max:255',
            'duration_minutes' => 'nullable|integer|min:0',
            'is_published' => 'sometimes|boolean',
        ]);

        $course->update($validated);

        return response()->json($course->load(['modules.lessons', 'creator']));
    }

    public function destroy(Request $request, Course $course)
    {
        $this->requireManagerOrHigher($request);

        $course->delete();

        return response()->json(['message' => 'Course deleted successfully.']);
    }

    public function addModule(Request $request, Course $course)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
        ]);

        $validated['course_id'] = $course->id;

        $module = CourseModule::create($validated);

        return response()->json($module->load('lessons'), 201);
    }

    public function getModules(Course $course)
    {
        return response()->json($course->modules()->with('lessons')->orderBy('order_index')->get());
    }
}
