<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LearningController extends Controller
{
    /**
     * List all enrollments (managers+) or filtered by employee.
     */
    public function enrollments(Request $request)
    {
        $query = Enrollment::with(['employee.user', 'course']);

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('course_id')) {
            $query->where('course_id', $request->input('course_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate(20));
    }

    /**
     * Remove an enrollment.
     */
    public function destroyEnrollment(Request $request, Enrollment $enrollment)
    {
        $this->requireManagerOrHigher($request);

        $enrollment->delete();

        return response()->json(['message' => 'Enrollment removed successfully.']);
    }

    /**
     * List published courses available for learning.
     */
    public function courses(Request $request)
    {
        $query = Course::where('is_published', true)
            ->with(['modules.lessons', 'creator']);

        if ($request->has('category')) {
            $query->where('category', $request->input('category'));
        }

        return response()->json($query->paginate(20));
    }

    /**
     * Enroll the authenticated employee in a course.
     */
    public function enroll(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'course_id' => 'required|exists:courses,id',
        ]);

        $enrollment = Enrollment::firstOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'course_id' => $validated['course_id'],
            ],
            [
                'status' => 'active',
                'enrolled_at' => now(),
            ]
        );

        return response()->json($enrollment->load(['employee', 'course']), 201);
    }

    /**
     * Mark a lesson as complete for the authenticated enrollment.
     */
    public function completeLesson(Request $request)
    {
        $validated = $request->validate([
            'enrollment_id' => 'required|exists:enrollments,id',
            'lesson_id' => 'required|exists:lessons,id',
        ]);

        $progress = Progress::updateOrCreate(
            [
                'enrollment_id' => $validated['enrollment_id'],
                'lesson_id' => $validated['lesson_id'],
            ],
            [
                'is_completed' => true,
                'completed_at' => now(),
            ]
        );

        $enrollment = Enrollment::find($validated['enrollment_id']);
        $this->maybeCompleteCourse($enrollment);

        return response()->json($progress->load(['enrollment', 'lesson']), 201);
    }

    /**
     * Get learning progress for an enrollment.
     */
    public function progress(Request $request)
    {
        $request->validate([
            'enrollment_id' => 'required|exists:enrollments,id',
        ]);

        $enrollment = Enrollment::with(['employee', 'course.modules.lessons', 'progress.lesson'])
            ->find($request->input('enrollment_id'));

        $course = $enrollment->course;
        $totalLessons = $course->modules->flatMap->lessons->count();
        $completedLessons = $enrollment->progress->where('is_completed', true)->count();

        return response()->json([
            'enrollment' => $enrollment,
            'total_lessons' => $totalLessons,
            'completed_lessons' => $completedLessons,
            'progress_percent' => $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100, 2) : 0,
        ]);
    }

    protected function maybeCompleteCourse(Enrollment $enrollment): void
    {
        $course = $enrollment->course->load('modules.lessons');
        $total = $course->modules->flatMap->lessons->count();

        if ($total === 0) {
            return;
        }

        $completed = $enrollment->progress()->where('is_completed', true)->count();

        if ($completed >= $total) {
            $enrollment->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        }
    }
}
