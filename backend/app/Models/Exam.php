<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One exam attached to either a Training or a Course via `examinable`.
 */
class Exam extends Model
{
    use Archivable, HasFactory;

    protected $fillable = [
        'examinable_type',
        'examinable_id',
        'prerequisite_course_id',
        'title',
        'instructions',
        'passing_percent',
        'time_limit_minutes',
        'max_attempts',
        'shuffle_questions',
        'available_from',
        'available_until',
        'is_published',
        'created_by',
    ];

    protected $casts = [
        'passing_percent' => 'integer',
        'time_limit_minutes' => 'integer',
        'max_attempts' => 'integer',
        'shuffle_questions' => 'boolean',
        'available_from' => 'datetime',
        'available_until' => 'datetime',
        'is_published' => 'boolean',
    ];

    public function examinable()
    {
        return $this->morphTo();
    }

    public function questions()
    {
        return $this->hasMany(ExamQuestion::class)->orderBy('sort_order');
    }

    public function attempts()
    {
        return $this->hasMany(ExamAttempt::class);
    }

    // Optional gate: employees must finish this course before starting an attempt.
    public function prerequisiteCourse()
    {
        return $this->belongsTo(Course::class, 'prerequisite_course_id')->withArchived();
    }

    /**
     * null = no blocker; otherwise the reason to show the employee.
     * A deleted course releases the gate — and so do archived or unpublished
     * ones, since they can never be finished and would dead-end the exam.
     */
    public function prerequisiteBlocker(Employee $employee): ?string
    {
        if (! $this->prerequisite_course_id) {
            return null;
        }
        $course = $this->prerequisiteCourse;
        if (! $course || $course->isArchived() || ! $course->is_published) {
            return null;
        }
        $finished = Enrollment::where('employee_id', $employee->id)
            ->where('course_id', $course->id)
            ->where('status', 'completed')
            ->exists();

        return $finished ? null : "Finish the course \"{$course->title}\" first.";
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Publishing an exam adds a certificate requirement retroactively: an
     * attendee who was granted one before the exam existed — and has not
     * passed — no longer meets the rule, so the grant is revoked and the
     * employee is told. Covers every publish path (controller and seeders).
     */
    protected static function booted(): void
    {
        static::saved(function (Exam $exam) {
            if (! $exam->wasChanged('is_published') || ! $exam->is_published) {
                return;
            }
            $examinable = $exam->examinable;
            if (! $examinable instanceof Training) {
                return;
            }

            Attendance::with('employee.user')
                ->whereNotNull('certificate_granted_at')
                ->whereHas('session', fn ($session) => $session->where('training_id', $examinable->id))
                ->get()
                ->filter(fn ($attendance) => $attendance->employee && static::publishedExamBlocker($attendance->employee, $examinable) !== null)
                ->each(function ($attendance) use ($examinable) {
                    $attendance->forceFill(['certificate_granted_at' => null, 'certificate_granted_by' => null])->save();
                    app(\App\Services\NotificationService::class)->forEmployee(
                        $attendance->employee,
                        'certificate_revoked',
                        'Certificate requirement changed',
                        'A published exam was added to '.($examinable->title ?? 'a training').'; the certificate is re-granted once the new requirement is met.',
                        ['training_id' => $examinable->id, 'attendance_id' => $attendance->id]
                    );
                });
        });
    }

    /**
     * Admin, or the Trainer account the parent training/course is assigned to.
     * The parent is looked up past the archive scope so an archived training's
     * exams still have an owner.
     */
    public function isManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['Admin'])) {
            return true;
        }

        return $user->hasRole('Trainer') && (int) $this->ownerTrainerId() === (int) $user->id;
    }

    public function ownerTrainerId(): ?int
    {
        $class = match ($this->examinable_type) {
            Training::class, Course::class => $this->examinable_type,
            default => null,
        };

        return $class ? $class::withArchived()->find($this->examinable_id)?->trainer_id : null;
    }

    /** Inside the (nullable) available_from / available_until window. */
    public function withinAvailabilityWindow(): bool
    {
        $now = now();

        return (! $this->available_from || $this->available_from->lte($now))
            && (! $this->available_until || $this->available_until->gte($now));
    }

    /**
     * Who may take it: marked present/late in at least one session of the
     * training. Exams on courses were sunset — employees can no longer start
     * one, though existing rows stay readable for managers.
     */
    public function isEmployeeEligible(Employee $employee): bool
    {
        return match ($this->examinable_type) {
            Course::class => false,
            Training::class => Attendance::where('employee_id', $employee->id)
                ->whereIn('status', Attendance::ATTENDED)
                ->whereHas('session', fn ($session) => $session->where('training_id', $this->examinable_id))
                ->exists(),
            default => false,
        };
    }

    /**
     * Why the employee cannot start this exam — or null when nothing stands
     * in the way. A prerequisite course is the whole gate when one is set:
     * finishing it earns the attempt, no session attendance needed. Without
     * a course gate, attendance in one of the training's sessions decides.
     */
    public function eligibilityBlocker(Employee $employee): ?string
    {
        if ($this->prerequisite_course_id) {
            return $this->prerequisiteBlocker($employee) !== null ? 'prerequisite' : null;
        }

        return $this->isEmployeeEligible($employee) ? null : 'attendance';
    }

    /**
     * The certificate gate: when a training/course has published exams, the
     * employee needs a passed attempt on each before a certificate is granted.
     * Returns the blocker text, or null when nothing stands in the way.
     */
    public static function publishedExamBlocker(Employee $employee, Model $examinable): ?string
    {
        $examIds = static::publishedExamIds($examinable);
        if ($examIds->isEmpty()) {
            return null;
        }

        $passedExams = ExamAttempt::whereIn('exam_id', $examIds)
            ->where('employee_id', $employee->id)
            ->where('passed', true)
            ->distinct()
            ->count('exam_id');

        return $passedExams >= $examIds->count() ? null : 'Exam not passed yet';
    }

    /**
     * The 'Exam' roster column, per employee: 'passed' when every published
     * exam has a passed attempt, 'failed' when a finished attempt exists but
     * the pass is still missing, 'not_taken' otherwise. Empty when the
     * examinable has no published exam (nothing to report).
     */
    public static function examStatusMap(Model $examinable, iterable $employeeIds): array
    {
        $examIds = static::publishedExamIds($examinable);
        $employeeIds = collect($employeeIds)->filter()->values();
        if ($examIds->isEmpty() || $employeeIds->isEmpty()) {
            return [];
        }

        $attempts = ExamAttempt::whereIn('exam_id', $examIds)
            ->whereIn('employee_id', $employeeIds)
            ->get(['exam_id', 'employee_id', 'status', 'passed']);

        $map = [];
        foreach ($employeeIds as $employeeId) {
            $mine = $attempts->where('employee_id', $employeeId);
            $map[$employeeId] = $mine->where('passed', true)->pluck('exam_id')->unique()->count() >= $examIds->count()
                ? 'passed'
                : ($mine->whereIn('status', ['submitted', 'graded'])->isEmpty() ? 'not_taken' : 'failed');
        }

        return $map;
    }

    private static function publishedExamIds(Model $examinable): \Illuminate\Support\Collection
    {
        return static::where('examinable_type', $examinable->getMorphClass())
            ->where('examinable_id', $examinable->getKey())
            ->where('is_published', true)
            ->pluck('id');
    }
}
