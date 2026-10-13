<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\ExamScorer;
use Illuminate\Http\Request;

/**
 * Phase 4 exam taking: employees start and autosave attempts, the server
 * scores on submit, and trainers/Admin grade the pending short answers.
 */
class ExamAttemptController extends Controller
{
    // Starts attempt_no = max(previous) + 1, capped by the exam's max_attempts.
    // An existing in_progress attempt is returned instead — attempts resume.
    public function store(Request $request, Exam $exam, ExamScorer $scorer)
    {
        $user = $request->user();
        $employee = $user->employee;
        abort_unless($employee, 403, 'Only employees can take exams.');

        // Archived exams never reach this (route binding); unpublished ones are
        // invisible to anyone but staff.
        abort_unless($exam->is_published || $exam->isManagedBy($user), 404);
        abort_unless($exam->withinAvailabilityWindow(), 422, 'This exam is not available right now.');
        // One gate check: a set prerequisite course is the gate itself;
        // otherwise session attendance decides.
        $blocker = $exam->eligibilityBlocker($employee);
        if ($blocker === 'prerequisite') {
            abort(response()->json([
                'message' => $exam->prerequisiteBlocker($employee),
                'prerequisite_course_id' => $exam->prerequisiteCourse?->id,
                'prerequisite_course_title' => $exam->prerequisiteCourse?->title,
            ], 403));
        }
        abort_if($blocker !== null, 403, 'You are not eligible for this exam.');

        // Resumable: one in_progress attempt at a time.
        $existing = $exam->attempts()
            ->where('employee_id', $employee->id)
            ->where('status', 'in_progress')
            ->latest('attempt_no')
            ->first();
        if ($existing) {
            return response()->json($this->payload($existing, $scorer));
        }

        $used = $exam->attempts()->where('employee_id', $employee->id)->count();
        abort_unless($used < $exam->max_attempts, 422, 'No attempts remaining for this exam.');

        $questionIds = $exam->questions()->pluck('id')->all();
        $order = $questionIds;
        if ($exam->shuffle_questions) {
            // Stored once on the attempt so the order is stable across autosaves.
            shuffle($order);
        }

        $attempt = $exam->attempts()->create([
            'employee_id' => $employee->id,
            'attempt_no' => $used + 1,
            'started_at' => now(),
            'answers' => ['_order' => $order],
            'status' => 'in_progress',
        ]);

        return response()->json($this->payload($attempt, $scorer), 201);
    }

    // Never leaks correct answers before the attempt is submitted.
    public function show(Request $request, ExamAttempt $examAttempt, ExamScorer $scorer)
    {
        $this->authorizeView($request, $examAttempt);

        return response()->json($this->payload($examAttempt, $scorer));
    }

    // Autosave of answers while the attempt is still in_progress.
    public function update(Request $request, ExamAttempt $examAttempt, ExamScorer $scorer)
    {
        $this->authorizeOwner($request, $examAttempt);
        abort_unless($examAttempt->status === 'in_progress', 422, 'This attempt has already been submitted.');

        $exam = $examAttempt->exam;
        abort_if(
            $exam->time_limit_minutes && $examAttempt->started_at->copy()->addMinutes($exam->time_limit_minutes)->isPast(),
            422,
            'Time limit exceeded'
        );

        $validated = $request->validate(['answers' => 'required|array']);

        // Only known question ids and the display order may be written —
        // never `_marks` or other meta keys.
        $writable = collect($validated['answers'])
            ->only([...$exam->questions()->pluck('id')->all(), '_order'])
            ->all();
        // array_replace, not array_merge: question ids are array keys and
        // array_merge would renumber them.
        $examAttempt->update(['answers' => array_replace($examAttempt->answers ?? [], $writable)]);

        return response()->json($this->payload($examAttempt->fresh(), $scorer));
    }

    // Scores everything except ungraded short answers in one pass.
    public function submit(Request $request, ExamAttempt $examAttempt, ExamScorer $scorer)
    {
        $this->authorizeOwner($request, $examAttempt);
        abort_unless($examAttempt->status === 'in_progress', 422, 'This attempt has already been submitted.');

        // Submitting after the deadline is fine: autosave is already blocked,
        // so what is saved is all that could have been answered.
        $examAttempt->submitted_at = now();
        $scorer->finalize($examAttempt);

        return response()->json($this->payload($examAttempt->fresh(), $scorer));
    }

    // Trainer/Admin records the marks (auto score pre-filled); sets percent/passed.
    public function grade(Request $request, ExamAttempt $examAttempt, ExamScorer $scorer)
    {
        $exam = $examAttempt->exam;
        abort_unless($exam->isManagedBy($request->user()), 403, 'You can only grade exams on your own trainings and courses.');
        abort_unless(
            in_array($examAttempt->status, ['submitted', 'graded'], true),
            422,
            'Only submitted attempts can be graded.'
        );

        $questions = $exam->questions()->get()->keyBy('id');
        $validated = $request->validate([
            'marks' => 'required|array|min:1',
            'marks.*.question_id' => 'required|integer|distinct',
            'marks.*.points' => 'required|numeric|min:0',
        ]);
        foreach ($validated['marks'] as $mark) {
            $question = $questions->get($mark['question_id']);
            abort_unless($question, 422, 'Every mark must name a question of this exam.');
            abort_unless($mark['points'] <= $question->points, 422, 'Marks cannot exceed a question\'s points.');
        }

        // Every still-pending short answer needs a mark before grading closes.
        $auto = $scorer->score($examAttempt);
        $pending = collect($auto)->filter(fn ($r) => $r['pending'])->keys();
        $marked = collect($validated['marks'])->pluck('question_id');
        abort_unless($pending->diff($marked)->isEmpty(), 422, 'Every pending short answer needs a mark.');

        $answers = $examAttempt->answers ?? [];
        // array_replace keeps the question-id keys (array_merge renumbers them).
        $answers['_marks'] = array_replace(
            $answers['_marks'] ?? [],
            $marked->mapWithKeys(fn ($id) => [$id => collect($validated['marks'])->firstWhere('question_id', $id)['points']])->all()
        );
        $examAttempt->answers = $answers;
        $scorer->finalize($examAttempt);

        $examAttempt->forceFill([
            'status' => 'graded',
            'graded_by' => $request->user()->id,
            'graded_at' => now(),
        ])->save();

        return response()->json($this->payload($examAttempt->fresh(), $scorer));
    }

    private function authorizeOwner(Request $request, ExamAttempt $attempt): void
    {
        abort_unless(
            (int) $request->user()->employee?->id === (int) $attempt->employee_id,
            403,
            'You can only work on your own attempts.'
        );
    }

    private function authorizeView(Request $request, ExamAttempt $attempt): void
    {
        $user = $request->user();
        abort_unless(
            (int) $user->employee?->id === (int) $attempt->employee_id || $attempt->exam->isManagedBy($user),
            403,
            'You can only view your own attempts.'
        );
    }

    /**
     * The attempt as a taker or grader sees it. `correct` and `explanation`
     * stay out until staff look, or the owner's attempt is graded.
     */
    private function payload(ExamAttempt $attempt, ExamScorer $scorer): array
    {
        $attempt->loadMissing(['exam.questions', 'employee.user']);
        $exam = $attempt->exam;
        $viewer = request()->user();
        $reveal = $exam->isManagedBy($viewer) || $attempt->status === 'graded';

        // The stored _order (shuffled at start) fixes the display sequence.
        $order = collect($attempt->answers['_order'] ?? []);
        $questions = $exam->questions
            ->sortBy(fn ($q) => ($i = $order->search($q->id)) === false ? PHP_INT_MAX : $i)
            ->values()
            ->map(fn ($q) => $q->only(array_filter([
                'id', 'type', 'prompt', 'options', 'points', 'sort_order',
                $reveal ? 'correct' : null,
                $reveal ? 'explanation' : null,
            ])));

        $deadline = $exam->time_limit_minutes
            ? $attempt->started_at->copy()->addMinutes($exam->time_limit_minutes)
            : null;

        $payload = [
            'id' => $attempt->id,
            'exam_id' => $attempt->exam_id,
            'employee_id' => $attempt->employee_id,
            'attempt_no' => $attempt->attempt_no,
            'status' => $attempt->status,
            'started_at' => $attempt->started_at,
            'submitted_at' => $attempt->submitted_at,
            'score_points' => $attempt->score_points,
            'max_points' => $attempt->max_points,
            'percent' => $attempt->percent,
            'passed' => $attempt->passed,
            'seconds_remaining' => $attempt->status === 'in_progress' && $deadline
                ? max(0, (int) now()->diffInSeconds($deadline, false))
                : null,
            // Saved answers only — _order/_marks never leave the server.
            'answers' => collect($attempt->answers ?? [])->except(['_order', '_marks']),
            'questions' => $questions,
        ];

        // Per-question feedback once results exist (or always, for staff).
        if ($reveal && $attempt->status !== 'in_progress') {
            $results = $scorer->markedResults($attempt);
            $payload['feedback'] = collect($results)->map(function ($result, $questionId) use ($exam) {
                return $result + ['explanation' => $exam->questions->firstWhere('id', $questionId)?->explanation];
            });
        }

        return $payload;
    }
}
