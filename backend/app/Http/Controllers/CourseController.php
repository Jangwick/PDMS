<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CourseController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = Course::query();

        if ($request->filled('category')) {
            $listQuery->where('category', $request->input('category'));
        }

        if ($request->filled('is_published')) {
            $isPublished = filter_var($request->input('is_published'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isPublished !== null) {
                $listQuery->where('is_published', $isPublished);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(category) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $courses = $listQuery->with(['modules.lessons', 'creator'])
            ->withCount('enrollments')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$courses->toArray(),
            'summary' => $summary,
        ]);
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
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date|required_with:start_date',
            // A session at the same time every day between the two dates.
            'session_start_time' => 'nullable|date_format:H:i',
            'session_end_time' => 'nullable|date_format:H:i|after:session_start_time|required_with:session_start_time',
        ]);

        $validated['created_by'] = Auth::id();
        $validated['is_published'] = $validated['is_published'] ?? false;

        $course = Course::create($validated);

        return response()->json($course->load('creator'), 201);
    }

    public function show(Request $request, Course $course)
    {
        return response()->json($course->load(['modules.lessons', 'creator', 'enrollments' => $this->ownRows($request), 'enrollments.employee']));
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
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date|required_with:start_date',
            // A session at the same time every day between the two dates.
            'session_start_time' => 'nullable|date_format:H:i',
            'session_end_time' => 'nullable|date_format:H:i|after:session_start_time|required_with:session_start_time',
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

    public function updateModule(Request $request, Course $course, CourseModule $module)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'order_index' => 'sometimes|integer|min:0',
        ]);

        $module->update($validated);

        return response()->json($module->load('lessons'));
    }

    public function destroyModule(Request $request, Course $course, CourseModule $module)
    {
        $this->requireManagerOrHigher($request);

        $module->delete();

        return response()->json(['message' => 'Module deleted successfully.']);
    }

    public function getLessons(Course $course, CourseModule $module)
    {
        return response()->json($module->lessons()->orderBy('order_index')->get());
    }

    public function addLesson(Request $request, Course $course, CourseModule $module)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'duration_minutes' => 'nullable|integer|min:0',
        ]);

        $validated['course_module_id'] = $module->id;
        $validated['order_index'] = $validated['order_index'] ?? 0;
        $validated['duration_minutes'] = $validated['duration_minutes'] ?? 0;

        $lesson = Lesson::create($validated);

        return response()->json($lesson, 201);
    }

    public function updateLesson(Request $request, Course $course, CourseModule $module, Lesson $lesson)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string|max:255',
            'order_index' => 'sometimes|integer|min:0',
            'duration_minutes' => 'sometimes|integer|min:0',
        ]);

        $lesson->update($validated);

        return response()->json($lesson);
    }

    public function destroyLesson(Request $request, Course $course, CourseModule $module, Lesson $lesson)
    {
        $this->requireManagerOrHigher($request);

        $lesson->delete();

        return response()->json(['message' => 'Lesson deleted successfully.']);
    }

    private function summary(Builder $query): array
    {
        return [
            'total' => (int) (clone $query)->count(),
            'published' => (int) (clone $query)->where('is_published', true)->count(),
            'drafts' => (int) (clone $query)->where('is_published', false)->count(),
            'modules' => (int) CourseModule::whereIn('course_id', (clone $query)->select('id'))->count(),
        ];
    }
}
