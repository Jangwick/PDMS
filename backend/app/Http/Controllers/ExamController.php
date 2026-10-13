<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Services\ExamGeneratorService;
use App\Services\ExamScorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Phase 4 exam engine — one exam attached to a Training or a Course.
 */
class ExamController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Exam::class;

    // New exams attach to trainings only — Learning Management is modules.
    // Legacy course exams stay readable/manageable, but can't be created or taken.
    private const EXAMINABLE_TYPES = [
        'training' => Training::class,
    ];

    // ?training_id=&course_id= filter; employees only see published exams they may take.
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Exam::query()->with('examinable')->withCount('questions');

        if ($user->hasAnyRole(['Admin'])) {
            $query = $this->applyArchivedFilter($query, $request);
        } elseif ($user->hasRole('Trainer')) {
            // A trainer only manages exams on trainings/courses they are assigned to.
            $query->whereHasMorph(
                'examinable',
                [Training::class, Course::class],
                fn (Builder $examinable) => $examinable->where('trainer_id', $user->id)
            );
        } else {
            // Employees: published exams inside the availability window on
            // trainings/courses they are eligible for (enrolled, or attended).
            $employeeId = (int) $user->employee?->id;
            $query->where('is_published', true)
                ->where(fn (Builder $q) => $q->whereNull('available_from')->orWhere('available_from', '<=', now()))
                ->where(fn (Builder $q) => $q->whereNull('available_until')->orWhere('available_until', '>=', now()))
                ->where(function (Builder $q) use ($employeeId) {
                    $q->where(function (Builder $c) use ($employeeId) {
                        $c->where('examinable_type', Course::class)
                            ->whereIn('examinable_id', Enrollment::where('employee_id', $employeeId)->select('course_id'));
                    })->orWhere(function (Builder $t) use ($employeeId) {
                        $t->where('examinable_type', Training::class)
                            ->whereIn('examinable_id', TrainingSession::whereHas('attendances', fn (Builder $a) => $a->where('employee_id', $employeeId)->whereIn('status', Attendance::ATTENDED))->select('training_id'));
                    });
                });
        }

        if ($request->filled('training_id')) {
            $query->where('examinable_type', Training::class)->where('examinable_id', $request->input('training_id'));
        }
        if ($request->filled('course_id')) {
            $query->where('examinable_type', Course::class)->where('examinable_id', $request->input('course_id'));
        }
        if ($request->integer('requires_course')) {
            // The "which exam does finishing this course unlock" lookup.
            $query->where('prerequisite_course_id', $request->integer('requires_course'));
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $exams = $query->latest()->paginate($perPage);

        // The employee's own attempts summary, so the page can offer "Resume / Retake".
        if (! $user->hasAnyRole(['Admin', 'Trainer'])) {
            $employeeId = (int) $user->employee?->id;
            $completedCourses = Enrollment::where('employee_id', $employeeId)->where('status', 'completed')->pluck('course_id');
            $exams->getCollection()->load(['attempts' => fn ($q) => $q->where('employee_id', $employeeId), 'prerequisiteCourse']);
            $exams->getCollection()->each(function (Exam $exam) use ($completedCourses) {
                $attempts = $exam->getRelation('attempts');
                $exam->setAttribute('my_attempts', [
                    'attempts_used' => $attempts->count(),
                    'best_percent' => $attempts->whereNotNull('percent')->max('percent'),
                    'passed' => $attempts->contains('passed', true),
                ]);
                $exam->unsetRelation('attempts');
                if ($exam->prerequisiteCourse) {
                    $exam->setAttribute('prerequisite', [
                        'course_id' => $exam->prerequisiteCourse->id,
                        'course_title' => $exam->prerequisiteCourse->title,
                        'completed' => $completedCourses->contains($exam->prerequisiteCourse->id),
                    ]);
                }
            });
        }

        return response()->json($exams);
    }

    public function store(Request $request)
    {
        $validated = $this->validatedExam($request);

        $class = self::EXAMINABLE_TYPES[$validated['examinable_type']];
        $examinable = $class::withArchived()->find($validated['examinable_id']);
        abort_unless($examinable, 422, 'That training or course does not exist.');

        $user = $request->user();
        abort_unless(
            $user->hasAnyRole(['Admin']) || ($user->hasRole('Trainer') && (int) $examinable->trainer_id === (int) $user->id),
            403,
            'You can only create exams on your own trainings and courses.'
        );

        $validated['examinable_type'] = $class;
        $validated['created_by'] = $user->id;
        // A training exam defaults its course gate to the training's own course;
        // an explicit prerequisite_course_id still wins.
        if ($examinable instanceof Training) {
            $validated['prerequisite_course_id'] ??= $examinable->course_id;
        }
        $exam = Exam::create($validated);

        return response()->json($exam->load('examinable'), 201);
    }

    /**
     * Draft an exam's title, instructions and questions with AI. Always
     * unpublished — the manager reviews the questions before anyone can take
     * it. Trainings only (exams no longer attach to courses).
     */
    public function generate(Request $request, ExamGeneratorService $generator)
    {
        $validated = $request->validate([
            'examinable_id' => 'required|integer|min:1',
            'questions' => 'sometimes|integer|min:3|max:15',
        ]);

        $training = Training::find($validated['examinable_id']);
        abort_unless($training, 422, 'That training does not exist.');

        $user = $request->user();
        abort_unless(
            $user->hasAnyRole(['Admin']) || ($user->hasRole('Trainer') && (int) $training->trainer_id === (int) $user->id),
            403,
            'You can only generate exams on your own trainings.'
        );

        $exam = $generator->generate($training, (int) $request->input('questions', 10), $user->id);

        return response()->json($exam->load('examinable'), 201);
    }

    public function show(Request $request, Exam $exam)
    {
        $user = $request->user();
        $exam->loadMissing('examinable');

        if ($exam->isManagedBy($user)) {
            $exam->load('questions');
            $attempts = $exam->attempts()->get(['status', 'percent', 'passed']);

            return response()->json([
                ...$exam->toArray(),
                'attempts_summary' => [
                    'taken' => $attempts->whereIn('status', ['submitted', 'graded'])->count(),
                    'in_progress' => $attempts->where('status', 'in_progress')->count(),
                    'passed' => $attempts->where('passed', true)->count(),
                    'average_percent' => round((float) $attempts->whereNotNull('percent')->avg('percent'), 2),
                ],
            ]);
        }

        // Employees get published exams they are eligible for — unpublished
        // ones look like 404s, ineligible ones like 403s.
        abort_unless($exam->is_published, 404);
        $employee = $user->employee;
        abort_unless($employee && $exam->isEmployeeEligible($employee), 403, 'You are not eligible for this exam.');

        return response()->json([
            ...$exam->toArray(),
            // `correct` and `explanation` never leave the server before submission.
            'questions' => $exam->questions->map(fn ($q) => $q->only(['id', 'type', 'prompt', 'options', 'points', 'sort_order'])),
            'attempts' => $exam->attempts()
                ->where('employee_id', $employee->id)
                ->latest('attempt_no')
                ->get(['id', 'attempt_no', 'status', 'percent', 'passed', 'score_points', 'max_points', 'submitted_at']),
        ]);
    }

    // Also owns the is_published toggle.
    public function update(Request $request, Exam $exam)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only manage exams on your own trainings and courses.');

        $validated = $this->validatedExam($request, sometimes: true);

        // Publishing asks that there is something to answer.
        if (($validated['is_published'] ?? false) && $exam->questions()->count() === 0) {
            abort(422, 'Add at least one question before publishing.');
        }

        if (isset($validated['examinable_type'])) {
            $class = self::EXAMINABLE_TYPES[$validated['examinable_type']];
            $examinable = $class::withArchived()->find($validated['examinable_id'] ?? 0);
            abort_unless($examinable, 422, 'That training or course does not exist.');
            abort_unless(
                $request->user()->hasAnyRole(['Admin']) || (int) $examinable->trainer_id === (int) $request->user()->id,
                403,
                'You can only move an exam to your own trainings and courses.'
            );
            $validated['examinable_type'] = $class;
        }

        $exam->update($validated);

        return response()->json($exam->load('examinable'));
    }

    // Results table for the trainer/Admin; ?format=csv exports.
    public function results(Request $request, Exam $exam)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only see results on your own trainings and courses.');

        $attempts = $exam->attempts()
            ->with('employee.user')
            ->whereIn('status', ['submitted', 'graded'])
            ->latest('submitted_at')
            ->get();

        $training = $exam->examinable;
        $employeeIds = $attempts->pluck('employee_id')->unique();
        $examStatuses = $training instanceof Training ? Exam::examStatusMap($training, $employeeIds) : [];
        $attendanceByEmployee = $training instanceof Training
            ? Attendance::with('session')->whereIn('employee_id', $employeeIds)
                ->whereHas('session', fn ($query) => $query->where('training_id', $training->id))
                ->get()->groupBy('employee_id')
            : collect();
        $eligibility = $attempts->unique('employee_id')->mapWithKeys(function ($attempt) use ($training, $examStatuses, $attendanceByEmployee) {
            $attended = $attendanceByEmployee->get($attempt->employee_id, collect())->whereIn('status', Attendance::ATTENDED);
            $reason = match (true) {
                ! ($training instanceof Training) => 'No active training linked to this exam.',
                ! $attempt->employee => 'Employee profile is unavailable.',
                $attended->isEmpty() => 'Attendance must be present or late.',
                ! $attended->contains(fn ($attendance) => $attendance->isEligibleForCertificate()) => 'Wait for an attended session to end (not cancelled).',
                isset($examStatuses[$attempt->employee_id]) && $examStatuses[$attempt->employee_id] !== 'passed' => 'Pass all published training exams.',
                default => null,
            };

            return [$attempt->employee_id => [
                'certificate_eligible' => $reason === null,
                'certificate_eligibility_reason' => $reason,
            ]];
        });

        if ($request->input('format') === 'csv') {
            return response()->streamDownload(function () use ($attempts, $eligibility) {
                $stream = fopen('php://output', 'w');
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, ['Employee', 'Code', 'Attempt', 'Status', 'Score', 'Percent', 'Passed', 'Submitted', 'Certification', 'Certification requirement']);
                foreach ($attempts as $attempt) {
                    fputcsv($stream, [
                        $this->csvCell($attempt->employee?->user?->name),
                        $this->csvCell($attempt->employee?->employee_code),
                        $attempt->attempt_no,
                        $attempt->status,
                        $attempt->score_points === null ? '' : (float) $attempt->score_points.'/'.(float) $attempt->max_points,
                        $attempt->percent === null ? '' : (float) $attempt->percent,
                        $attempt->passed === null ? '' : ($attempt->passed ? 'Yes' : 'No'),
                        $attempt->submitted_at?->format('Y-m-d H:i'),
                        $eligibility[$attempt->employee_id]['certificate_eligible'] ? 'Eligible' : 'Not eligible',
                        $eligibility[$attempt->employee_id]['certificate_eligibility_reason'],
                    ]);
                }
                fclose($stream);
            }, 'exam-'.$exam->id.'-results.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $passed = $attempts->where('passed', true)->count();
        $gradedPercents = $attempts->whereNotNull('percent')->pluck('percent');

        return response()->json([
            'rows' => $attempts->map(fn ($attempt) => [
                'id' => $attempt->id,
                'employee' => [
                    'id' => $attempt->employee_id,
                    'name' => $attempt->employee?->user?->name,
                    'code' => $attempt->employee?->employee_code,
                ],
                'attempt_no' => $attempt->attempt_no,
                'status' => $attempt->status,
                'score_points' => $attempt->score_points,
                'max_points' => $attempt->max_points,
                'percent' => $attempt->percent,
                'passed' => $attempt->passed,
                'submitted_at' => $attempt->submitted_at,
                ...$eligibility[$attempt->employee_id],
            ])->values(),
            'summary' => [
                'taken' => $attempts->count(),
                'submitted' => $attempts->where('status', 'submitted')->count(),
                'graded' => $attempts->where('status', 'graded')->count(),
                'passed' => $passed,
                'pass_rate' => $attempts->count() ? round($passed / $attempts->count() * 100, 1) : 0,
                'average_percent' => round((float) $gradedPercents->avg(), 1),
            ],
        ]);
    }

    // Every finished attempt, newest first, with each question's given answer,
    // answer key and auto score — the review + override surface. Submit already
    // grades everything; marks here adjust the result.
    public function grading(Request $request, Exam $exam, ExamScorer $scorer)
    {
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only grade exams on your own trainings.');

        $questions = $exam->questions()->get();

        $attempts = $exam->attempts()
            ->with('employee.user')
            ->whereIn('status', ['submitted', 'graded'])
            ->latest('submitted_at')
            ->get()
            ->map(function ($attempt) use ($questions, $scorer) {
                $results = $scorer->markedResults($attempt);
                $given = collect($attempt->answers ?? [])->except(['_order', '_marks']);

                return [
                    'id' => $attempt->id,
                    'attempt_no' => $attempt->attempt_no,
                    'status' => $attempt->status,
                    'score_points' => $attempt->score_points,
                    'max_points' => $attempt->max_points,
                    'percent' => $attempt->percent,
                    'passed' => $attempt->passed,
                    'submitted_at' => $attempt->submitted_at,
                    'graded_at' => $attempt->graded_at,
                    'employee' => [
                        'id' => $attempt->employee_id,
                        'name' => $attempt->employee?->user?->name,
                        'code' => $attempt->employee?->employee_code,
                    ],
                    'questions' => $questions->map(function ($q) use ($given, $results) {
                        $optionText = fn ($key) => collect($q->options ?? [])->firstWhere('key', $key)['text'] ?? $key;
                        $answer = $given->get($q->id);
                        // Choice answers store option keys — show the text they picked.
                        if (in_array($q->type, ['multiple_choice', 'multiple_select', 'true_false'], true)) {
                            $answer = is_array($answer) ? array_map($optionText, $answer) : ($answer === null ? null : $optionText($answer));
                        }

                        return [
                            'question_id' => $q->id,
                            'prompt' => $q->prompt,
                            'type' => $q->type,
                            'max_points' => $q->points,
                            'answer' => $answer,
                            'accepted' => in_array($q->type, ['short_answer'], true)
                                ? $q->correct
                                : collect($q->correct ?? [])->map($optionText)->all(),
                            'auto' => $results[$q->id]['earned'],
                            'pending' => $results[$q->id]['pending'],
                            'correct' => $results[$q->id]['correct'],
                            'explanation' => $q->explanation,
                        ];
                    })->values(),
                ];
            })
            ->values();

        return response()->json(['attempts' => $attempts]);
    }

    private function validatedExam(Request $request, bool $sometimes = false): array
    {
        $when = $sometimes ? 'sometimes' : 'required';

        return $request->validate([
            'examinable_type' => ($sometimes ? 'sometimes|' : '').'required|in:'.implode(',', array_keys(self::EXAMINABLE_TYPES)),
            'examinable_id' => ($sometimes ? 'sometimes|' : '').'required|integer|min:1',
            'title' => "$when|string|max:255",
            'instructions' => 'sometimes|nullable|string',
            'passing_percent' => "$when|integer|min:1|max:100",
            'time_limit_minutes' => 'sometimes|nullable|integer|min:1',
            'max_attempts' => 'sometimes|integer|min:1|max:10',
            'shuffle_questions' => 'sometimes|boolean',
            'available_from' => 'sometimes|nullable|date',
            'available_until' => 'sometimes|nullable|date|after:available_from',
            'is_published' => 'sometimes|boolean',
            'prerequisite_course_id' => 'sometimes|nullable|exists:courses,id',
        ]);
    }

    private function csvCell(mixed $value): string
    {
        $cell = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}
