<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Training;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * A published demo exam on the "Cybersecurity" training, when that training
 * exists. Idempotent — the exam keys off title + examinable and each question
 * off its prompt, so re-running is a no-op. Also marks employee.one present on
 * the first session so the exam is takeable in the demo.
 */
class CybersecurityExamSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $training = Training::where('title', 'Cybersecurity')->first();
        if (! $training) {
            return;
        }

        $trainer = User::where('email', 'trainer.one@example.com')->first();

        $exam = Exam::firstOrCreate(
            [
                'examinable_type' => Training::class,
                'examinable_id' => $training->id,
                'title' => 'Cybersecurity fundamentals check',
            ],
            [
                'instructions' => 'Answer every question before the time runs out.',
                'passing_percent' => 70,
                'time_limit_minutes' => 20,
                'max_attempts' => 2,
                'shuffle_questions' => true,
                'is_published' => true,
                'created_by' => $trainer?->id,
            ]
        );

        // Gate the exam on the matching course: employees must finish it first.
        // Only fills an unset value — an admin's later change wins.
        if (! $exam->prerequisite_course_id) {
            $course = Course::whereRaw('LOWER(title) LIKE ?', ['%cyber%'])
                ->orWhereRaw('LOWER(description) LIKE ?', ['%cyber%'])
                ->first();
            if ($course) {
                $exam->forceFill(['prerequisite_course_id' => $course->id])->save();
            }
        }

        $questions = [
            [
                'type' => 'multiple_choice',
                'prompt' => 'What does a firewall do?',
                'options' => [
                    ['key' => 'a', 'text' => 'Filters network traffic against a set of rules'],
                    ['key' => 'b', 'text' => 'Encrypts files on a hard drive'],
                    ['key' => 'c', 'text' => 'Cools down overheated servers'],
                    ['key' => 'd', 'text' => 'Backs up the database automatically'],
                ],
                'correct' => ['a'],
                'points' => 1,
            ],
            [
                'type' => 'multiple_choice',
                'prompt' => 'Which is the strongest password practice?',
                'options' => [
                    ['key' => 'a', 'text' => 'Reusing one complex password everywhere'],
                    ['key' => 'b', 'text' => 'A long unique passphrase per account, stored in a manager'],
                    ['key' => 'c', 'text' => 'Your birthday plus the company name'],
                    ['key' => 'd', 'text' => 'Writing it on a sticky note by your desk'],
                ],
                'correct' => ['b'],
                'points' => 1,
            ],
            [
                'type' => 'multiple_select',
                'prompt' => 'Which are signs of a phishing email? Select all that apply.',
                'options' => [
                    ['key' => 'a', 'text' => 'Urgent threats demanding immediate action'],
                    ['key' => 'b', 'text' => 'A sender address that mimics a real domain'],
                    ['key' => 'c', 'text' => 'Unexpected attachments or links'],
                    ['key' => 'd', 'text' => 'A message from a known colleague about an ongoing project'],
                ],
                'correct' => ['a', 'b', 'c'],
                'points' => 2,
            ],
            [
                'type' => 'true_false',
                'prompt' => 'Connecting to public Wi-Fi for company work is safe without a VPN.',
                'options' => [
                    ['key' => 'true', 'text' => 'True'],
                    ['key' => 'false', 'text' => 'False'],
                ],
                'correct' => ['false'],
                'points' => 1,
            ],
            [
                'type' => 'short_answer',
                'prompt' => 'What should you do first if you suspect your account was compromised?',
                'options' => null,
                'correct' => ['report', 'it', 'security', 'change password', 'change my password', 'report it'],
                'points' => 1,
                'explanation' => 'Report it to IT/security immediately so the account can be secured.',
            ],
        ];

        foreach ($questions as $index => $question) {
            ExamQuestion::firstOrCreate(
                ['exam_id' => $exam->id, 'prompt' => $question['prompt']],
                $question + ['sort_order' => $index + 1]
            );
        }

        // Make the exam takeable in the demo: employee.one attended the first session.
        $session = $training->sessions()->orderBy('id')->first();
        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'employee.one@example.com'))->first();
        if ($session && $employee) {
            Attendance::updateOrCreate(
                ['training_session_id' => $session->id, 'employee_id' => $employee->id],
                ['status' => 'present', 'check_in' => $session->start_time]
            );
        }
    }
}
