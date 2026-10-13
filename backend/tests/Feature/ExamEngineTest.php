<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\JobPosition;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\ExamScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExamEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $trainer;
    private User $otherTrainer;
    private Employee $alice;
    private Employee $bob;
    private Training $training;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Trainer', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->admin = $this->userWithRole('Admin', 'admin@pdms.ph');
        $this->trainer = $this->userWithRole('Trainer', 'trainer@pdms.ph');
        $this->otherTrainer = $this->userWithRole('Trainer', 'trainer.two@pdms.ph');
        $this->alice = $this->employee('Alice Reyes', 'alice@pdms.ph', 'EMP-001', $department, $position);
        $this->bob = $this->employee('Bob Cruz', 'bob@pdms.ph', 'EMP-002', $department, $position);

        $this->training = Training::create(['title' => 'Workplace Safety', 'trainer_id' => $this->trainer->id]);
        $this->course = Course::create(['title' => 'Safety Basics', 'is_published' => true, 'created_by' => $this->admin->id, 'trainer_id' => $this->trainer->id]);
    }

    public function test_exam_builder_and_scoring_of_every_question_type(): void
    {
        $exam = $this->examOn($this->training);

        // Only Admin or the owning trainer can build an exam.
        $this->as($this->otherTrainer)->putJson("/api/exams/{$exam->id}", ['title' => 'Hijack'])->assertForbidden();
        $this->as($this->alice->user)->postJson('/api/exams', [
            'examinable_type' => 'training', 'examinable_id' => $this->training->id,
            'title' => 'Nope', 'passing_percent' => 50,
        ])->assertForbidden();

        // Publishing needs at least one question.
        $this->as($this->trainer)->putJson("/api/exams/{$exam->id}", ['is_published' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Add at least one question before publishing.');

        $mc = $this->question($exam, 'multiple_choice', [
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'b', 'text' => 'B']],
            'correct' => ['b'],
        ]);
        $ms = $this->question($exam, 'multiple_select', [
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'c', 'text' => 'C'], ['key' => 'd', 'text' => 'D']],
            'correct' => ['a', 'c'],
            'points' => 2,
        ]);
        $tf = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $sa = $this->question($exam, 'short_answer', ['correct' => ['supervisor', 'the supervisor']]);

        // A correct key outside the options is refused.
        $this->as($this->trainer)->postJson("/api/exams/{$exam->id}/questions", [
            'type' => 'multiple_choice', 'prompt' => 'Bad',
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'b', 'text' => 'B']],
            'correct' => ['z'],
        ])->assertStatus(422);

        $this->as($this->trainer)->putJson("/api/exams/{$exam->id}", ['is_published' => true])->assertOk()
            ->assertJsonPath('is_published', true);

        // Alice is eligible: she attended a session of this training.
        $session = TrainingSession::create([
            'training_id' => $this->training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHours(2),
            'status' => 'completed',
        ]);
        Attendance::create(['training_session_id' => $session->id, 'employee_id' => $this->alice->id, 'status' => 'present']);

        $attempt = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")
            ->assertCreated()
            ->assertJsonPath('attempt_no', 1)
            ->assertJsonPath('status', 'in_progress')
            ->assertJsonMissingPath('questions.0.correct')
            ->assertJsonMissingPath('questions.0.explanation')
            ->json();

        // Autosave, then submit: mc right, ms exact set, tf wrong, sa normalized match.
        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attempt['id']}", [
            'answers' => [$mc->id => 'b', $ms->id => ['a', 'c'], $tf->id => 'false', $sa->id => '  SUPERVISOR '],
        ])->assertOk();

        $submitted = $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attempt['id']}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'graded')
            ->assertJsonPath('passed', true)
            ->json();

        // 1 + 2 + 0 + 1 = 4 of 5 points.
        $this->assertSame('4.00', $submitted['score_points']);
        $this->assertSame('5.00', $submitted['max_points']);
        $this->assertSame('80.00', $submitted['percent']);

        // Auto-grading is not human grading.
        $attempt = ExamAttempt::find($attempt['id']);
        $this->assertNull($attempt->graded_by);
        $this->assertNull($attempt->graded_at);

        // The owner now sees feedback and the correct answers.
        $viewed = $this->as($this->alice->user)->getJson("/api/exam-attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('passed', true)
            ->assertJsonPath("feedback.{$mc->id}.earned", 1)
            ->assertJsonPath("feedback.{$tf->id}.earned", 0)
            ->json();
        $this->assertSame(['b'], $viewed['questions'][0]['correct']);
    }

    public function test_multiple_select_is_all_or_nothing(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true]);
        $ms = $this->question($exam, 'multiple_select', [
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'c', 'text' => 'C'], ['key' => 'd', 'text' => 'D']],
            'correct' => ['a', 'c'],
            'points' => 2,
        ]);
        $scorer = app(ExamScorer::class);
        $attempt = ExamAttempt::create([
            'exam_id' => $exam->id, 'employee_id' => $this->alice->id,
            'attempt_no' => 1, 'started_at' => now(), 'status' => 'in_progress',
        ]);

        foreach ([
            [['a', 'c'], 2],   // exact set
            [['c', 'a'], 2],   // order does not matter
            [['a'], 0],        // half right
            [['a', 'c', 'd'], 0], // a key too many
            [['x', 'y'], 0],
            ['a', 0],          // not even an array
            [null, 0],
        ] as [$given, $earned]) {
            $attempt->update(['answers' => [$ms->id => $given]]);
            $this->assertSame($earned, $scorer->score($attempt->fresh())[$ms->id]['earned'], 'given: '.json_encode($given));
        }
    }

    public function test_submit_auto_evaluates_and_a_grader_can_override(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'passing_percent' => 50]);
        $mc = $this->question($exam, 'multiple_choice', [
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'b', 'text' => 'B']],
            'correct' => ['a'],
        ]);
        $sa = $this->question($exam, 'short_answer', ['correct' => ['supervisor'], 'points' => 2]);
        $this->attend($this->alice);

        $attemptId = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');
        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attemptId}", [
            'answers' => [$mc->id => 'a', $sa->id => 'no idea'],
        ])->assertOk();

        // Fully auto-evaluated on submit: unmatched short answer earns 0 → 1/3 = 33.33, failed.
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'graded')
            ->assertJsonPath('percent', '33.33')
            ->assertJsonPath('passed', false);

        // The grading view lists the attempt with its answers and the key.
        $queue = $this->as($this->trainer)->getJson("/api/exams/{$exam->id}/grading")
            ->assertOk()
            ->assertJsonCount(1, 'attempts')
            ->assertJsonPath('attempts.0.employee.name', 'Alice Reyes')
            ->json();
        $saRow = collect($queue['attempts'][0]['questions'])->firstWhere('question_id', $sa->id);
        $this->assertSame('no idea', $saRow['answer']);
        $this->assertSame(['supervisor'], $saRow['accepted']);
        $this->assertSame(0, $saRow['auto']);

        // Wrong people and wrong marks are refused.
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/grade", ['marks' => [['question_id' => $sa->id, 'points' => 2]]])->assertForbidden();
        $this->as($this->otherTrainer)->postJson("/api/exam-attempts/{$attemptId}/grade", ['marks' => [['question_id' => $sa->id, 'points' => 2]]])->assertForbidden();
        $this->as($this->admin)->postJson("/api/exam-attempts/{$attemptId}/grade", ['marks' => [['question_id' => $mc->id, 'points' => 99]]])->assertStatus(422);

        // Override: partial credit 1 of 2 → 2/3 = 66.67 >= 50 → passed.
        $this->as($this->trainer)->postJson("/api/exam-attempts/{$attemptId}/grade", [
            'marks' => [['question_id' => $sa->id, 'points' => 1]],
        ])->assertOk()->assertJsonPath('status', 'graded')->assertJsonPath('passed', true);

        $attempt = ExamAttempt::find($attemptId);
        $this->assertSame('66.67', $attempt->percent);
        $this->assertSame($this->trainer->id, $attempt->graded_by);
        $this->assertNotNull($attempt->graded_at);
    }

    public function test_an_empty_short_answer_scores_zero_without_pending(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'passing_percent' => 50]);
        $mc = $this->question($exam, 'multiple_choice', [
            'options' => [['key' => 'a', 'text' => 'A'], ['key' => 'b', 'text' => 'B']],
            'correct' => ['a'],
        ]);
        $this->question($exam, 'short_answer', ['correct' => ['supervisor']]);
        $this->attend($this->alice);

        $attemptId = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');
        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attemptId}", ['answers' => [$mc->id => 'a']])->assertOk();
        // Nothing pending: auto-graded straight through at 1/2 = 50.
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'graded')
            ->assertJsonPath('percent', '50.00')
            ->assertJsonPath('passed', true);
    }

    public function test_attempts_resume_and_are_capped_by_max_attempts(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'max_attempts' => 2]);
        $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);

        $first = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json();
        // Starting again returns the same in_progress attempt.
        $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")
            ->assertOk()
            ->assertJsonPath('id', $first['id'])
            ->assertJsonPath('attempt_no', 1);

        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$first['id']}/submit")->assertOk();
        $second = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json();
        $this->assertSame(2, $second['attempt_no']);
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$second['id']}/submit")->assertOk();

        $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertStatus(422);
    }

    public function test_the_time_limit_blocks_autosave_but_submit_still_scores(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'time_limit_minutes' => 15]);
        $q = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);

        $attempt = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json();
        $this->assertGreaterThan(850, $attempt['seconds_remaining']);
        $this->assertLessThanOrEqual(900, $attempt['seconds_remaining']);

        $this->travelTo(now()->addMinutes(16));

        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attempt['id']}", ['answers' => [$q->id => 'true']])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Time limit exceeded');

        // The answer was never saved, so the submit scores what was there: 0.
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attempt['id']}/submit")
            ->assertOk()
            ->assertJsonPath('status', 'graded')
            ->assertJsonPath('passed', false);
        $this->assertSame([], collect(ExamAttempt::find($attempt['id'])->answers)->except('_order')->all());
    }

    public function test_eligibility_rules_and_sunset_course_exams(): void
    {
        $courseExam = $this->examOn($this->course, ['is_published' => true]);
        $trainingExam = $this->examOn($this->training, ['is_published' => true]);

        // New exams attach to trainings only; course rows can no longer be created.
        $this->as($this->admin)->postJson('/api/exams', [
            'examinable_type' => 'course', 'examinable_id' => $this->course->id,
            'title' => 'Nope', 'passing_percent' => 50,
        ])->assertStatus(422);

        // Legacy course exams are inert: no employee can start one, enrolled or not.
        $this->as($this->alice->user)->postJson("/api/exams/{$courseExam->id}/attempts")->assertForbidden();
        Enrollment::create(['employee_id' => $this->alice->id, 'course_id' => $this->course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
        $this->as($this->alice->user)->postJson("/api/exams/{$courseExam->id}/attempts")->assertForbidden();

        // Training exam: present/late attendance on a session, nothing else counts.
        $session = TrainingSession::create([
            'training_id' => $this->training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHours(2),
            'status' => 'completed',
        ]);
        $this->as($this->bob->user)->postJson("/api/exams/{$trainingExam->id}/attempts")->assertForbidden();
        Attendance::create(['training_session_id' => $session->id, 'employee_id' => $this->bob->id, 'status' => 'absent']);
        $this->as($this->bob->user)->postJson("/api/exams/{$trainingExam->id}/attempts")->assertForbidden();
        Attendance::where('employee_id', $this->bob->id)->update(['status' => 'late']);
        $this->as($this->bob->user)->postJson("/api/exams/{$trainingExam->id}/attempts")->assertCreated();
    }

    public function test_availability_window_and_unpublished_exams(): void
    {
        $this->attend($this->alice);

        $future = $this->examOn($this->training, ['is_published' => true, 'available_from' => now()->addDay()]);
        $past = $this->examOn($this->training, ['is_published' => true, 'available_until' => now()->subDay(), 'title' => 'Old']);
        $draft = $this->examOn($this->training, ['is_published' => false, 'title' => 'Draft']);
        $open = $this->examOn($this->training, ['is_published' => true, 'title' => 'Open']);

        // Outside the window → no start; the list does not offer them either.
        $this->as($this->alice->user)->postJson("/api/exams/{$future->id}/attempts")->assertStatus(422);
        $this->as($this->alice->user)->postJson("/api/exams/{$past->id}/attempts")->assertStatus(422);
        $listed = $this->as($this->alice->user)->getJson('/api/exams')->assertOk()->json('data');
        $this->assertSame([$open->id], collect($listed)->pluck('id')->all());

        // Unpublished is a 404 for the employee, whatever they try.
        $this->as($this->alice->user)->getJson("/api/exams/{$draft->id}")->assertNotFound();
        $this->as($this->alice->user)->postJson("/api/exams/{$draft->id}/attempts")->assertNotFound();

        // Staff see everything.
        $this->as($this->admin)->getJson('/api/exams')->assertOk()->assertJsonPath('total', 4);
        $this->as($this->trainer)->getJson("/api/exams/{$draft->id}")->assertOk();
    }

    public function test_employee_index_shows_own_attempt_summary(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'passing_percent' => 60]);
        $q = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);

        $attemptId = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');
        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attemptId}", ['answers' => [$q->id => 'false']])->assertOk();
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/submit")->assertOk();

        $this->as($this->alice->user)->getJson('/api/exams')
            ->assertOk()
            ->assertJsonPath('data.0.my_attempts.attempts_used', 1)
            ->assertJsonPath('data.0.my_attempts.best_percent', '0.00')
            ->assertJsonPath('data.0.my_attempts.passed', false);
    }

    public function test_employees_only_touch_their_own_attempts(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true]);
        $q = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);

        $attemptId = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');

        $this->as($this->bob->user)->getJson("/api/exam-attempts/{$attemptId}")->assertForbidden();
        $this->as($this->bob->user)->putJson("/api/exam-attempts/{$attemptId}", ['answers' => [$q->id => 'true']])->assertForbidden();
        $this->as($this->bob->user)->postJson("/api/exam-attempts/{$attemptId}/submit")->assertForbidden();

        // After submitting, autosave and a second submit are refused.
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/submit")->assertOk();
        $this->as($this->alice->user)->putJson("/api/exam-attempts/{$attemptId}", ['answers' => [$q->id => 'true']])->assertStatus(422);
        $this->as($this->alice->user)->postJson("/api/exam-attempts/{$attemptId}/submit")->assertStatus(422);

        // The trainer who owns the training can look inside.
        $this->as($this->trainer)->getJson("/api/exam-attempts/{$attemptId}")
            ->assertOk()
            ->assertJsonPath("questions.0.correct", ['true']);
    }

    public function test_results_table_summary_and_csv_export(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'passing_percent' => 50]);
        $q = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);
        $this->attend($this->bob);

        $this->takeAndSubmit($exam, $this->alice, [$q->id => 'true']);   // pass
        $this->takeAndSubmit($exam, $this->bob, [$q->id => 'false']);   // fail

        $this->as($this->alice->user)->getJson("/api/exams/{$exam->id}/results")->assertForbidden();
        $this->as($this->otherTrainer)->getJson("/api/exams/{$exam->id}/results")->assertForbidden();

        $results = $this->as($this->trainer)->getJson("/api/exams/{$exam->id}/results")
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('summary.taken', 2)
            ->assertJsonPath('summary.graded', 2)
            ->assertJsonPath('summary.passed', 1)
            ->json();
        // Whole floats come back as ints (50.0 → 50), so compare numerically.
        $this->assertEquals(50.0, (float) $results['summary']['pass_rate']);
        $this->assertEquals(50.0, (float) $results['summary']['average_percent']);

        $csv = $this->as($this->admin)->get("/api/exams/{$exam->id}/results?format=csv");
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Employee,Code,Attempt,Status,Score,Percent,Passed,Submitted', $content);
        $this->assertStringContainsString('Alice Reyes', $content);
    }

    public function test_results_show_current_certificate_eligibility(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'max_attempts' => 3]);
        $question = $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);
        $this->takeAndSubmit($exam, $this->alice, [$question->id => 'false']);
        $url = "/api/exams/{$exam->id}/results";

        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false)
            ->assertJsonPath('rows.0.certificate_eligibility_reason', 'Pass all published training exams.');

        $this->takeAndSubmit($exam, $this->alice, [$question->id => 'true']);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', true)
            ->assertJsonPath('rows.1.certificate_eligible', true)
            ->assertJsonPath('rows.0.certificate_eligibility_reason', null);
        $csv = $this->as($this->trainer)->get($url.'?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Certification', $csv);
        $this->assertStringContainsString('Eligible', $csv);

        $secondExam = $this->examOn($this->training, ['is_published' => true]);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false);
        $secondExam->update(['is_published' => false]);

        $attendance = Attendance::where('employee_id', $this->alice->id)->firstOrFail();
        $attendance->session->update(['end_time' => now()->addDay()]);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false)
            ->assertJsonPath('rows.0.certificate_eligibility_reason', 'Wait for an attended session to end (not cancelled).');

        $attendance->session->update(['end_time' => now()->subHour(), 'status' => 'cancelled']);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false);
        $attendance->session->update(['status' => 'completed']);
        $attendance->update(['status' => 'absent']);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false)
            ->assertJsonPath('rows.0.certificate_eligibility_reason', 'Attendance must be present or late.');
        $attendance->update(['status' => 'late']);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', true);
        $this->assertNull($attendance->fresh()->certificate_granted_at);

        $attendance->session->archive($this->admin);
        $this->as($this->trainer)->getJson($url)->assertOk()
            ->assertJsonPath('rows.0.certificate_eligible', false);
    }

    public function test_the_training_certificate_waits_for_a_passed_exam(): void
    {
        $session = TrainingSession::create([
            'training_id' => $this->training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHours(2),
            'status' => 'completed',
        ]);
        $attendance = Attendance::create(['training_session_id' => $session->id, 'employee_id' => $this->alice->id, 'status' => 'present']);

        // No exam → the certificate is granted as before.
        $this->as($this->admin)->postJson("/api/training-attendance/{$attendance->id}/certificate")->assertOk();

        // Publishing an exam afterwards is a new requirement: the grant made
        // before it existed is revoked until Alice passes.
        $draft = $this->examOn($this->training, ['is_published' => false]);
        $this->question($draft, 'true_false', ['correct' => ['true']]);
        $this->as($this->trainer)->putJson("/api/exams/{$draft->id}", ['is_published' => true])->assertOk();
        $this->assertNull($attendance->fresh()->certificate_granted_at);
        $this->assertDatabaseHas('notifications', ['type' => 'certificate_revoked']);
        $this->as($this->trainer)->putJson("/api/exams/{$draft->id}", ['is_published' => false])->assertOk();

        $exam = $this->examOn($this->training, ['is_published' => true, 'passing_percent' => 50]);
        $q = $this->question($exam, 'true_false', ['correct' => ['true']]);

        $this->as($this->admin)->postJson("/api/training-attendance/{$attendance->id}/certificate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Exam not passed yet');

        // A failed attempt still blocks it.
        $this->takeAndSubmit($exam, $this->alice, [$q->id => 'false']);
        $this->as($this->admin)->postJson("/api/training-attendance/{$attendance->id}/certificate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Exam not passed yet');

        // Passing unblocks it — and the roster now marks her eligible.
        $this->takeAndSubmit($exam, $this->alice, [$q->id => 'true']);
        $row = $this->as($this->admin)->getJson('/api/trainings')
            ->json('data.0.sessions.0.attendances.0.exam_status');
        $this->assertSame('passed', $row);
        $this->as($this->admin)->postJson("/api/training-attendance/{$attendance->id}/certificate")->assertOk();
    }

    public function test_a_prerequisite_course_gates_the_training_exam(): void
    {
        $exam = $this->examOn($this->training, [
            'is_published' => true,
            'prerequisite_course_id' => $this->course->id,
        ]);
        $this->question($exam, 'true_false', ['correct' => ['true']]);
        $this->attend($this->alice);

        // Attended the training but has not finished the course yet.
        $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")
            ->assertForbidden()
            ->assertJsonPath('message', "Finish the course \"{$this->course->title}\" first.")
            ->assertJsonPath('prerequisite_course_id', $this->course->id)
            ->assertJsonPath('prerequisite_course_title', $this->course->title);

        // Enrolled but not finished is still not enough.
        $enrollment = Enrollment::create(['employee_id' => $this->alice->id, 'course_id' => $this->course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
        $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertForbidden();

        // Completed the course → the exam unlocks, and the list advertises it.
        $enrollment->update(['status' => 'completed', 'completed_at' => now()]);
        $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated();

        $listed = $this->as($this->alice->user)->getJson("/api/exams?training_id={$this->training->id}")
            ->assertOk()->json('data.0.prerequisite');
        $this->assertSame($this->course->title, $listed['course_title']);
        $this->assertTrue($listed['completed']);
    }

    public function test_an_archived_or_unpublished_prerequisite_does_not_block(): void
    {
        $this->attend($this->alice);

        // A draft prerequisite can never be finished — it must not gate.
        $draftCourse = Course::create([
            'title' => 'Draft', 'is_published' => false,
            'created_by' => $this->admin->id, 'trainer_id' => $this->trainer->id,
        ]);
        $draftGated = $this->examOn($this->training, [
            'is_published' => true, 'prerequisite_course_id' => $draftCourse->id, 'title' => 'Draft gated',
        ]);
        $this->question($draftGated, 'true_false', ['correct' => ['true']]);
        $this->as($this->alice->user)->postJson("/api/exams/{$draftGated->id}/attempts")->assertCreated();

        // Same for an archived prerequisite.
        $this->course->archive($this->admin);
        $archivedGated = $this->examOn($this->training, [
            'is_published' => true, 'prerequisite_course_id' => $this->course->id, 'title' => 'Archived gated',
        ]);
        $this->question($archivedGated, 'true_false', ['correct' => ['true']]);
        $this->as($this->alice->user)->postJson("/api/exams/{$archivedGated->id}/attempts")->assertCreated();
    }

    public function test_the_employee_exam_list_shows_locked_exams_with_the_reason(): void
    {
        $exam = $this->examOn($this->training, [
            'is_published' => true,
            'prerequisite_course_id' => $this->course->id,
        ]);
        $this->question($exam, 'true_false', ['correct' => ['true']]);

        // A set prerequisite course is the whole gate: unfinished means
        // 'prerequisite' whether the employee attended a session or not.
        $row = collect($this->as($this->alice->user)->getJson('/api/exams')->assertOk()->json('data'))
            ->firstWhere('id', $exam->id);
        $this->assertFalse($row['eligible']);
        $this->assertSame('prerequisite', $row['locked_reason']);

        $this->attend($this->alice);
        $row = collect($this->as($this->alice->user)->getJson('/api/exams')->assertOk()->json('data'))
            ->firstWhere('id', $exam->id);
        $this->assertFalse($row['eligible']);
        $this->assertSame('prerequisite', $row['locked_reason']);

        // Finishing the course unlocks it — no attendance required.
        Enrollment::create([
            'employee_id' => $this->alice->id, 'course_id' => $this->course->id,
            'status' => 'completed', 'enrolled_at' => now(), 'completed_at' => now(),
        ]);
        $row = collect($this->as($this->alice->user)->getJson('/api/exams')->assertOk()->json('data'))
            ->firstWhere('id', $exam->id);
        $this->assertTrue($row['eligible']);
        $this->assertNull($row['locked_reason']);
    }

    public function test_a_training_exam_inherits_the_trainings_course_as_gate(): void
    {
        $linked = Training::create(['title' => 'Linked', 'trainer_id' => $this->trainer->id, 'course_id' => $this->course->id]);

        $response = $this->as($this->admin)->postJson('/api/exams', [
            'examinable_type' => 'training', 'examinable_id' => $linked->id,
            'title' => 'Check', 'passing_percent' => 50,
        ])->assertCreated();

        $this->assertSame($this->course->id, $response->json('prerequisite_course_id'));
    }

    public function test_the_course_certificate_ignores_exams(): void
    {
        $enrollment = Enrollment::create([
            'employee_id' => $this->alice->id, 'course_id' => $this->course->id,
            'status' => 'completed', 'enrolled_at' => now()->subDays(5), 'completed_at' => now()->subDay(),
        ]);

        // The roster no longer reports an exam column for courses.
        $this->as($this->admin)->getJson("/api/learning/courses/{$this->course->id}/enrollments")
            ->assertOk()
            ->assertJsonMissingPath('enrollments.0.exam_status');

        // Even a published legacy course exam does not gate the certificate.
        $this->examOn($this->course, ['is_published' => true]);
        $this->as($this->admin)->getJson("/api/learning/courses/{$this->course->id}/enrollments")
            ->assertOk()
            ->assertJsonPath('enrollments.0.certificate_blocker', null);
        $this->as($this->admin)->postJson("/api/learning/enrollments/{$enrollment->id}/certificate")->assertOk();
    }

    public function test_shuffle_is_stored_once_and_questions_can_be_reordered(): void
    {
        $exam = $this->examOn($this->training, ['is_published' => true, 'shuffle_questions' => true]);
        $q1 = $this->question($exam, 'true_false', ['prompt' => 'Q1', 'correct' => ['true']]);
        $q2 = $this->question($exam, 'true_false', ['prompt' => 'Q2', 'correct' => ['true']]);
        $q3 = $this->question($exam, 'true_false', ['prompt' => 'Q3', 'correct' => ['true']]);
        $this->attend($this->alice);

        $attemptId = $this->as($this->alice->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');
        $order = ExamAttempt::find($attemptId)->answers['_order'];
        $this->assertEqualsCanonicalizing([$q1->id, $q2->id, $q3->id], $order);

        // The display order is fixed for the whole attempt.
        $first = $this->as($this->alice->user)->getJson("/api/exam-attempts/{$attemptId}")->json('questions');
        $second = $this->as($this->alice->user)->getJson("/api/exam-attempts/{$attemptId}")->json('questions');
        $this->assertSame(array_column($first, 'id'), array_column($second, 'id'));
        $this->assertSame(array_column($first, 'id'), $order);

        // Reorder takes the full id list; anything else is refused.
        $this->as($this->trainer)->postJson("/api/exams/{$exam->id}/questions/reorder", ['order' => [$q1->id]])->assertStatus(422);
        $this->as($this->trainer)->postJson("/api/exams/{$exam->id}/questions/reorder", ['order' => [$q3->id, $q1->id, $q2->id]])
            ->assertOk()
            ->assertJsonPath('0.id', $q3->id);
        $this->assertSame([$q3->id, $q1->id, $q2->id], $exam->questions()->pluck('id')->all());
    }

    // Eligibility for a training exam: present on one of its sessions.
    private function attend(Employee $employee): void
    {
        $session = TrainingSession::create([
            'training_id' => $this->training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHours(2),
            'status' => 'completed',
        ]);
        Attendance::create(['training_session_id' => $session->id, 'employee_id' => $employee->id, 'status' => 'present']);
    }

    private function takeAndSubmit(Exam $exam, Employee $employee, array $answers): void
    {
        $attemptId = $this->as($employee->user)->postJson("/api/exams/{$exam->id}/attempts")->assertCreated()->json('id');
        if ($answers) {
            $this->as($employee->user)->putJson("/api/exam-attempts/{$attemptId}", ['answers' => $answers])->assertOk();
        }
        $this->as($employee->user)->postJson("/api/exam-attempts/{$attemptId}/submit")->assertOk();
    }

    private function examOn(Training|Course $examinable, array $attributes = []): Exam
    {
        return Exam::create(array_merge([
            'examinable_type' => $examinable->getMorphClass(),
            'examinable_id' => $examinable->id,
            'title' => 'Assessment',
            'passing_percent' => 60,
            'created_by' => $this->admin->id,
        ], $attributes));
    }

    private function question(Exam $exam, string $type, array $attributes = []): ExamQuestion
    {
        return ExamQuestion::create(array_merge([
            'exam_id' => $exam->id,
            'type' => $type,
            'prompt' => 'Question '.$type.' '.ExamQuestion::count(),
            'points' => 1,
            'sort_order' => (int) $exam->questions()->max('sort_order') + 1,
        ], $attributes));
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code, Department $department, JobPosition $position): Employee
    {
        $user = $this->userWithRole('Employee', $email);
        $user->update(['name' => $name]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    /**
     * The guard remembers the first authenticated user for the rest of a
     * test, so drop it before a request made as someone else.
     */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
