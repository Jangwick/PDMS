<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LearningController extends Controller
{
    /**
     * List all enrollments (managers+) or filtered by employee/course/status.
     */
    public function enrollments(Request $request)
    {
        $listQuery = Enrollment::with(['employee.user', 'course']);

        if ($request->filled('employee_id')) {
            $listQuery->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('course_id')) {
            $listQuery->where('course_id', $request->input('course_id'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('course', fn (Builder $course) => $course->whereRaw('LOWER(title) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $enrollments = $listQuery->latest('enrolled_at')->paginate($perPage);

        return response()->json([
            ...$enrollments->toArray(),
            'summary' => $summary,
        ]);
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
        $query = Course::where('is_published', true)->with(['modules.lessons', 'creator']);

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        return response()->json($query->paginate(20));
    }

    /**
     * Enroll an employee in a course.
     */
    public function enroll(Request $request)
    {
        $this->requireManagerOrHigher($request);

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
                'status' => 'enrolled',
                'enrolled_at' => now(),
            ]
        );
        $enrollment->load(['employee', 'course']);

        if ($enrollment->wasRecentlyCreated && $enrollment->employee?->user) {
            $courseTitle = $enrollment->course?->title ?? 'a course';

            app(NotificationService::class)->forEmployee(
                $enrollment->employee,
                'course_enrolled',
                'Enrolled in course',
                "You have been enrolled in {$courseTitle}.",
                ['enrollment_id' => $enrollment->id, 'course_id' => $enrollment->course_id]
            );
        }

        return response()->json($enrollment, 201);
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

    private function summary(Builder $query): array
    {
        $statusCounts = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'total' => (int) $statusCounts->sum(),
            'enrolled' => (int) ($statusCounts['enrolled'] ?? 0),
            'in_progress' => (int) ($statusCounts['in_progress'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'dropped' => (int) ($statusCounts['dropped'] ?? 0),
        ];
    }
}
