<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Employee;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\Training;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * One published demo exam on the trainer's training (Phase 4). Idempotent —
 * the exam keys off title + examinable and each question off its prompt, so
 * re-running is a no-op.
 */
class ExamDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $trainer = User::where('email', 'trainer.one@example.com')->first();
        $training = ($trainer ? Training::where('trainer_id', $trainer->id)->first() : null)
            ?? Training::first();
        if (! $training) {
            return;
        }

        $exam = Exam::firstOrCreate(
            [
                'examinable_type' => Training::class,
                'examinable_id' => $training->id,
                'title' => 'Final assessment',
            ],
            [
                'instructions' => 'Answer every question. Short answers are reviewed by the trainer.',
                'passing_percent' => 70,
                'time_limit_minutes' => 30,
                'max_attempts' => 2,
                'shuffle_questions' => true,
                'is_published' => true,
                'created_by' => $trainer?->id,
            ]
        );

        $questions = [
            [
                'type' => 'multiple_choice',
                'prompt' => 'What does PPE stand for?',
                'options' => [
                    ['key' => 'a', 'text' => 'Personal Protective Equipment'],
                    ['key' => 'b', 'text' => 'Public Property Entrance'],
                    ['key' => 'c', 'text' => 'Professional Performance Evaluation'],
                    ['key' => 'd', 'text' => 'Private Parking Exemption'],
                ],
                'correct' => ['a'],
                'points' => 1,
            ],
            [
                'type' => 'multiple_choice',
                'prompt' => 'What is the first thing to do when you spot a fire?',
                'options' => [
                    ['key' => 'a', 'text' => 'Try to put it out yourself'],
                    ['key' => 'b', 'text' => 'Raise the alarm'],
                    ['key' => 'c', 'text' => 'Call your family'],
                    ['key' => 'd', 'text' => 'Take the elevator down'],
                ],
                'correct' => ['b'],
                'points' => 1,
            ],
            [
                'type' => 'multiple_select',
                'prompt' => 'Which of these count as PPE? Select all that apply.',
                'options' => [
                    ['key' => 'a', 'text' => 'Hard hat'],
                    ['key' => 'b', 'text' => 'Baseball cap'],
                    ['key' => 'c', 'text' => 'Safety goggles'],
                    ['key' => 'd', 'text' => 'Sunglasses'],
                ],
                'correct' => ['a', 'c'],
                'points' => 2,
            ],
            [
                'type' => 'true_false',
                'prompt' => 'It is acceptable to bypass a machine guard when you are in a hurry.',
                'options' => [
                    ['key' => 'true', 'text' => 'True'],
                    ['key' => 'false', 'text' => 'False'],
                ],
                'correct' => ['false'],
                'points' => 1,
            ],
            [
                'type' => 'short_answer',
                'prompt' => 'Who must you inform immediately about a workplace injury?',
                'options' => null,
                'correct' => ['supervisor', 'your supervisor', 'the supervisor', 'manager'],
                'points' => 1,
                'explanation' => 'Injuries are reported to the direct supervisor so an incident report can be filed.',
            ],
        ];

        foreach ($questions as $index => $question) {
            ExamQuestion::firstOrCreate(
                ['exam_id' => $exam->id, 'prompt' => $question['prompt']],
                $question + ['sort_order' => $index + 1]
            );
        }

        // One graded attempt so a fresh demo shows the exam engine's output,
        // not just the paper. Idempotent on (exam, employee, attempt_no).
        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'employee.one@example.com'))->first()
            ?? Employee::first();
        if ($employee) {
            $answers = ['_order' => $exam->questions()->orderBy('sort_order')->pluck('id')->all()];
            foreach ($exam->questions as $question) {
                $answers[$question->id] = $question->correct;
            }
            ExamAttempt::firstOrCreate(
                ['exam_id' => $exam->id, 'employee_id' => $employee->id, 'attempt_no' => 1],
                [
                    'started_at' => now()->subHour(),
                    'submitted_at' => now()->subMinutes(50),
                    'answers' => $answers,
                    'score_points' => $exam->questions->sum('points'),
                    'max_points' => $exam->questions->sum('points'),
                    'percent' => 100,
                    'passed' => true,
                    'graded_by' => $trainer?->id,
                    'graded_at' => now()->subMinutes(40),
                    'status' => 'graded',
                ]
            );
        }

        // A second exam on a COURSE (the other morph target) with one
        // submitted-but-ungraded attempt — it lands in the grading queue so
        // the short-answer review flow is visible in the demo.
        $course = Course::where('is_published', true)->orderBy('id')->first();
        $courseExam = $course ? Exam::firstOrCreate(
            [
                'examinable_type' => Course::class,
                'examinable_id' => $course->id,
                'title' => 'Course completion check',
            ],
            [
                'instructions' => 'Short assessment to unlock the certificate.',
                'passing_percent' => 60,
                'time_limit_minutes' => 15,
                'max_attempts' => 3,
                'shuffle_questions' => false,
                'is_published' => true,
                'created_by' => $trainer?->id,
            ]
        ) : null;

        if ($courseExam) {
            foreach ([
                [
                    'type' => 'multiple_choice',
                    'prompt' => 'What is the main goal of this course?',
                    'options' => [
                        ['key' => 'a', 'text' => 'Apply the skill on the job'],
                        ['key' => 'b', 'text' => 'Memorize the slides'],
                        ['key' => 'c', 'text' => 'Pass time'],
                        ['key' => 'd', 'text' => 'None of the above'],
                    ],
                    'correct' => ['a'],
                    'points' => 1,
                ],
                [
                    'type' => 'true_false',
                    'prompt' => 'Completing the final lesson is required before this exam.',
                    'options' => [
                        ['key' => 'true', 'text' => 'True'],
                        ['key' => 'false', 'text' => 'False'],
                    ],
                    'correct' => ['true'],
                    'points' => 1,
                ],
                [
                    'type' => 'short_answer',
                    'prompt' => 'In one sentence, what did you learn?',
                    'options' => null,
                    'correct' => ['learned', 'skill', 'practice'],
                    'points' => 2,
                    'explanation' => 'Free text — the trainer reads and marks it.',
                ],
            ] as $index => $question) {
                ExamQuestion::firstOrCreate(
                    ['exam_id' => $courseExam->id, 'prompt' => $question['prompt']],
                    $question + ['sort_order' => $index + 1]
                );
            }

            $taker = Employee::whereHas('user', fn ($q) => $q->where('email', 'like', '%@example.com'))
                ->where('id', '!=', $employee?->id ?? 0)->orderBy('id')->first();
            if ($taker) {
                $answers = ['_order' => $courseExam->questions()->orderBy('sort_order')->pluck('id')->all()];
                foreach ($courseExam->questions as $question) {
                    $answers[$question->id] = $question->type === 'short_answer'
                        ? 'I learned to apply the skill in daily practice.'
                        : $question->correct;
                }
                ExamAttempt::firstOrCreate(
                    ['exam_id' => $courseExam->id, 'employee_id' => $taker->id, 'attempt_no' => 1],
                    [
                        'started_at' => now()->subHours(2),
                        'submitted_at' => now()->subHours(2)->addMinutes(9),
                        'answers' => $answers,
                        'score_points' => 2, // auto-scored part only; short answer awaits the trainer
                        'max_points' => $courseExam->questions->sum('points'),
                        'percent' => 50,
                        'passed' => null,
                        'status' => 'submitted',
                    ]
                );
            }
        }
    }
}
