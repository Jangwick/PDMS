<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Progress;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class LearningController extends Controller
{
    use HandlesArchive;

    /**
     * List all enrollments (managers+) or filtered by employee/course/status.
     */
    public function enrollments(Request $request)
    {
        // An enrollment hides while its course or employee is archived.
        $listQuery = $this->applyArchivedFilter(Enrollment::with(['employee.user', 'course']), $request)
            ->whereHas('course')
            ->whereHas('employee');

        // Employees only see their own enrollments (0 matches nothing without an employee profile).
        if (! $request->user()->hasAnyRole(['Admin'])) {
            $listQuery->where('employee_id', (int) $request->user()->employee?->id);
        }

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
     * Archive an enrollment instead of deleting it.
     */
    public function archiveEnrollment(Request $request, $id)
    {
        $this->requireManagerOrHigher($request);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $enrollment = Enrollment::findOrFail($id);
        $enrollment->archive($request->user(), $request->string('reason')->trim()->value() ?: null);

        return response()->json(['message' => 'Enrollment archived.', 'data' => $enrollment]);
    }

    public function restoreEnrollment(Request $request, $id)
    {
        $this->requireManagerOrHigher($request);

        $enrollment = Enrollment::withArchived()->findOrFail($id);
        $enrollment->restore();

        return response()->json(['message' => 'Enrollment restored.', 'data' => $enrollment]);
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
        $validated = $request->validate([
            'employee_id' => 'nullable|exists:employees,id',
            'course_id' => 'required|exists:courses,id',
        ]);

        // An employee enrolls only themselves, and only in a published course;
        // an Admin enrolls anyone (employee_id required).
        if ($this->isAdmin($request)) {
            $request->validate(['employee_id' => 'required']);
        } else {
            $own = $this->ownEmployeeId($request);
            abort_unless($own, 403, 'This account has no employee profile.');
            abort_if(
                ($validated['employee_id'] ?? null) && (int) $validated['employee_id'] !== $own,
                403,
                'You can only enroll yourself.'
            );
            $validated['employee_id'] = $own;
            abort_unless(
                Course::whereKey($validated['course_id'])->where('is_published', true)->exists(),
                403,
                'You can only enroll yourself in a published course.'
            );
        }

        // Archived rows pass the exists check (it reads the table, not the scope), so check here.
        abort_if(Course::withArchived()->findOrFail($validated['course_id'])->isArchived(), 422, 'This course is archived.');
        abort_if(Employee::withArchived()->findOrFail($validated['employee_id'])->isArchived(), 422, 'This employee is archived.');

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

        $enrollment = Enrollment::findOrFail($validated['enrollment_id']);
        $this->authorizeEnrollment($request, $enrollment);
        abort_if($enrollment->status === 'dropped', 422, 'This enrollment has been dropped.');

        // Completing lessons earns a certificate, so only this course's lessons count.
        $belongsToCourse = Lesson::whereKey($validated['lesson_id'])
            ->whereHas('module', fn (Builder $module) => $module->where('course_id', $enrollment->course_id))
            ->exists();
        abort_unless($belongsToCourse, 422, 'That lesson is not part of this course.');

        $progress = Progress::updateOrCreate(
            [
                'enrollment_id' => $enrollment->id,
                'lesson_id' => $validated['lesson_id'],
            ],
            [
                'is_completed' => true,
                'completed_at' => now(),
            ]
        );

        if ($enrollment->status === 'enrolled') {
            $enrollment->update(['status' => 'in_progress']);
        }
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
            ->findOrFail($request->input('enrollment_id'));
        $this->authorizeEnrollment($request, $enrollment);

        // A course with nothing to finish completes on sight — the read is the finish line.
        $this->maybeCompleteCourse($enrollment);

        $course = $enrollment->course;
        $totalLessons = $course->modules->flatMap->lessons->count();
        $completedLessons = $enrollment->progress->where('is_completed', true)->count();

        return response()->json([
            'enrollment' => $enrollment,
            'total_lessons' => $totalLessons,
            'completed_lessons' => $completedLessons,
            // Completed rows can outnumber the lessons when one was archived
            // afterwards — the cap is the same 100 the roster reports.
            'progress_percent' => $enrollment->status === 'completed'
                ? 100
                : ($totalLessons > 0 ? min(round(($completedLessons / $totalLessons) * 100, 2), 100) : 0),
        ]);
    }

    protected function maybeCompleteCourse(Enrollment $enrollment): void
    {
        // A dropped enrollment stays dropped; a completed one keeps its first
        // completion date (it is the certificate date).
        if (in_array($enrollment->status, ['completed', 'dropped'], true)) {
            return;
        }

        $course = $enrollment->course->load('modules.lessons');
        $total = $course->modules->flatMap->lessons->count();
        $completed = $enrollment->progress()->where('is_completed', true)->count();

        // With no lessons left to finish the course is complete at 100%.
        if ($completed >= $total) {
            $enrollment->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            app(NotificationService::class)->forEmployee(
                $enrollment->employee,
                'course_completed',
                'Course completed',
                "You completed {$course->title}. Your certificate will be available once an Admin grants it.",
                ['enrollment_id' => $enrollment->id, 'course_id' => $course->id]
            );
        }
    }

    /**
     * Everyone enrolled in a course with their progress, for the Admin deciding on certificates.
     */
    public function courseRoster(Request $request, Course $course)
    {
        $this->requireManagerOrHigher($request);

        $totalLessons = Lesson::whereHas('module', fn (Builder $module) => $module->where('course_id', $course->id))->count();
        $enrollments = $course->enrollments()->with('employee.user')->orderBy('enrolled_at')->get();
        $completedLessons = Progress::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->where('is_completed', true)
            ->groupBy('enrollment_id')
            ->selectRaw('enrollment_id, count(*) as total')
            ->pluck('total', 'enrollment_id');
        $attendance = CourseAttendance::where('course_id', $course->id)->get(['employee_id', 'session_date', 'status']);
        $attended = $attendance->whereIn('status', Attendance::ATTENDED)->countBy('employee_id');
        return response()->json([
            // How many of the course's daily sessions have had attendance logged.
            'sessions_logged' => $attendance->unique('session_date')->count(),
            'sessions_total' => $course->sessionCount(),
            // Through toArray() so the dates come out as plain Y-m-d, like everywhere else.
            'course' => collect($course->toArray())->only(['id', 'title', 'category', 'start_date', 'end_date', 'session_start_time', 'session_end_time', 'has_ended']),
            'total_lessons' => $totalLessons,
            'enrollments' => $enrollments->map(function (Enrollment $enrollment) use ($course, $completedLessons, $totalLessons, $attended) {
                $completed = (int) $completedLessons->get($enrollment->id, 0);

                return [
                    'id' => $enrollment->id,
                    'employee_id' => $enrollment->employee_id,
                    'employee_name' => $enrollment->employee?->user?->name,
                    'status' => $enrollment->status,
                    'enrolled_at' => $enrollment->enrolled_at,
                    'completed_at' => $enrollment->completed_at,
                    'completed_lessons' => $completed,
                    // A completed enrollment is 100% even if it was completed without lesson records.
                    'progress_percent' => $enrollment->status === 'completed'
                        ? 100
                        : ($totalLessons > 0 ? (int) round(min($completed / $totalLessons, 1) * 100) : 0),
                    'certificate_granted_at' => $enrollment->certificate_granted_at,
                    'sessions_attended' => (int) $attended->get($enrollment->employee_id, 0),
                    // Null when the certificate can be granted; otherwise what is still missing.
                    'certificate_blocker' => $this->certificateBlocker($course, $enrollment, $totalLessons, $completed, (int) $attended->get($enrollment->employee_id, 0)),
                ];
            }),
        ]);
    }

    /**
     * The attendance sheet of a course: who is enrolled and what has been logged for each daily session.
     */
    public function courseAttendance(Request $request, Course $course)
    {
        $this->requireManagerOrHigher($request);

        return response()->json([
            'employees' => $course->enrollments()
                ->where('status', '!=', 'dropped')
                ->with('employee.user')
                ->get()
                ->map(fn (Enrollment $enrollment) => [
                    'employee_id' => $enrollment->employee_id,
                    'name' => $enrollment->employee?->user?->name ?? 'Employee #'.$enrollment->employee_id,
                ])
                ->sortBy('name')
                ->values(),
            'records' => CourseAttendance::where('course_id', $course->id)
                ->get(['employee_id', 'session_date', 'status'])
                // Postgres hands a date back as Y-m-d, SQLite as it was stored; keep the day only.
                ->map(fn (CourseAttendance $record) => [
                    'employee_id' => $record->employee_id,
                    'session_date' => substr((string) $record->session_date, 0, 10),
                    'status' => $record->status,
                ]),
        ]);
    }

    /**
     * Log (or correct) the attendance of one daily session. Sending a session again replaces what was there.
     */
    public function recordCourseAttendance(Request $request, $course)
    {
        $this->requireManagerOrHigher($request);

        // Writes under an archived course are a 422, not a 404.
        $course = Course::withArchived()->findOrFail($course);
        abort_if($course->isArchived(), 422, 'This course is archived.');

        $validated = $request->validate([
            'session_date' => 'required|date_format:Y-m-d',
            'records' => 'required|array|min:1',
            'records.*.employee_id' => 'required|integer|distinct',
            'records.*.status' => 'required|string|in:'.implode(',', CourseAttendance::STATUSES),
        ]);

        $date = $validated['session_date'];
        abort_unless($course->start_date && $course->end_date, 422, 'Set the course dates before logging attendance.');
        abort_unless(
            $date >= $course->start_date->format('Y-m-d') && $date <= $course->end_date->format('Y-m-d'),
            422,
            'That date is not one of this course\'s sessions.'
        );
        // "Today" at the office, not on the server's UTC clock.
        abort_if(
            $date > Carbon::now(config('app.business_timezone'))->format('Y-m-d'),
            422,
            'Attendance can be logged on the day of the session or afterwards.'
        );

        $enrolled = $course->enrollments()->where('status', '!=', 'dropped')->pluck('employee_id');
        $employeeIds = collect($validated['records'])->pluck('employee_id');
        abort_unless($employeeIds->diff($enrolled)->isEmpty(), 422, 'Only employees enrolled in this course can be marked.');

        foreach ($validated['records'] as $record) {
            CourseAttendance::updateOrCreate(
                ['course_id' => $course->id, 'employee_id' => $record['employee_id'], 'session_date' => $date],
                ['status' => $record['status'], 'recorded_by' => $request->user()->id]
            );
        }

        return response()->json(['session_date' => $date, 'recorded' => count($validated['records'])]);
    }

    /**
     * Admin's decision to certify an employee who has completed the course.
     */
    public function grantCertificate(Request $request, Enrollment $enrollment)
    {
        $this->requireManagerOrHigher($request);

        $course = $enrollment->course;
        $blocker = $this->certificateBlocker(
            $course,
            $enrollment,
            Lesson::whereHas('module', fn (Builder $module) => $module->where('course_id', $course->id))->count(),
            Progress::where('enrollment_id', $enrollment->id)->where('is_completed', true)->count(),
            CourseAttendance::where('course_id', $course->id)->where('employee_id', $enrollment->employee_id)->whereIn('status', Attendance::ATTENDED)->count()
        );
        abort_if($blocker !== null, 422, 'No certificate yet: '.$blocker);

        // Granting twice keeps the original date and does not notify again.
        if (! $enrollment->certificate_granted_at) {
            // A course with no lessons is finished by attending it: the grant is what completes it.
            if (! $enrollment->completed_at) {
                $enrollment->status = 'completed';
                $enrollment->completed_at = now();
            }
            $enrollment->certificate_granted_at = now();
            $enrollment->certificate_granted_by = $request->user()->id;
            $enrollment->save();

            $enrollment->load(['employee', 'course']);
            app(NotificationService::class)->forEmployee(
                $enrollment->employee,
                'certificate_earned',
                'Certificate earned',
                'You were granted a certificate for '.($enrollment->course?->title ?? 'a course').'.',
                ['enrollment_id' => $enrollment->id, 'course_id' => $enrollment->course_id]
            );
        }

        return response()->json($enrollment);
    }

    /**
     * What still stands between an enrollment and its certificate, or null when it can be granted.
     * A course with dates asks for three things: its last session is over, every lesson is done and
     * every daily session was attended. A course without dates only asks to be completed.
     */
    private function certificateBlocker(Course $course, Enrollment $enrollment, int $totalLessons, int $completedLessons, int $sessionsAttended): ?string
    {
        if ($enrollment->status === 'dropped') {
            return 'the enrollment was dropped.';
        }

        if ($course->end_date && ! $course->has_ended) {
            return 'the course runs until '.$course->end_date->format('F j, Y').'.';
        }

        // With no lessons to complete, a dated course is finished by attending it.
        $lessonsDone = $enrollment->status === 'completed'
            || ($totalLessons > 0 ? $completedLessons >= $totalLessons : $course->sessionCount() > 0);
        if (! $lessonsDone) {
            return $totalLessons > 0 ? "{$completedLessons} of {$totalLessons} lessons are completed." : 'the course is not completed.';
        }

        $sessions = $course->sessionCount();
        if ($sessionsAttended < $sessions) {
            return "attended {$sessionsAttended} of {$sessions} ".($sessions === 1 ? 'session' : 'sessions').'.';
        }

        return null;
    }

    public function revokeCertificate(Request $request, Enrollment $enrollment)
    {
        $this->requireManagerOrHigher($request);

        $enrollment->certificate_granted_at = null;
        $enrollment->certificate_granted_by = null;
        $enrollment->save();

        return response()->json($enrollment);
    }

    /**
     * The certificate for a completed course, once an Admin has granted it.
     */
    public function certificate(Request $request, Enrollment $enrollment)
    {
        $this->authorizeEnrollment($request, $enrollment);
        abort_unless(
            $enrollment->certificate_granted_at && $enrollment->completed_at,
            404,
            'No certificate has been granted for this course yet.'
        );

        $enrollment->load(['employee.user', 'course']);

        // The number is derived from the enrollment, so it never changes.
        return response()->json([
            'certificate_number' => sprintf('AN-%s-%06d', $enrollment->completed_at->format('Y'), $enrollment->id),
            'employee_name' => $enrollment->employee?->user?->name,
            'course_title' => $enrollment->course?->title,
            'course_category' => $enrollment->course?->category,
            'duration_minutes' => $enrollment->course?->totalMinutes(),
            'completed_at' => $enrollment->completed_at,
        ]);
    }

    /**
     * Admins act on any enrollment; everyone else only on their own.
     */
    private function authorizeEnrollment(Request $request, Enrollment $enrollment): void
    {
        $user = $request->user();

        abort_unless(
            $user->hasAnyRole(['Admin']) || (int) $user->employee?->id === (int) $enrollment->employee_id,
            403,
            'You can only access your own enrollments.'
        );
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
