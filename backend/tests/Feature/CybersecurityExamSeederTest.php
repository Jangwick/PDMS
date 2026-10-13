<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Employee;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Database\Seeders\CybersecurityExamSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CybersecurityExamSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_a_published_exam_and_is_repeatable(): void
    {
        $admin = User::factory()->create();
        $training = Training::create(['title' => 'Cybersecurity', 'trainer' => 'T']);
        TrainingSession::create([
            'training_id' => $training->id,
            'start_time' => now()->addDay(),
            'end_time' => now()->addDay()->addHour(),
            'capacity' => 20,
            'status' => 'scheduled',
        ]);
        $course = Course::create(['title' => 'Cybersecurity Awareness', 'is_published' => true, 'created_by' => $admin->id]);
        $employeeUser = User::factory()->create(['email' => 'employee.one@example.com']);
        Employee::create(['user_id' => $employeeUser->id, 'employee_code' => 'E1', 'status' => 'active', 'hire_date' => '2024-01-01', 'department_id' => \App\Models\Department::create(['name' => 'IT', 'code' => 'IT'])->id, 'job_position_id' => \App\Models\JobPosition::create(['department_id' => 1, 'title' => 'Dev', 'code' => 'DEV'])->id]);

        $this->seed(CybersecurityExamSeeder::class);
        $this->seed(CybersecurityExamSeeder::class); // re-run must be a no-op

        $exam = Exam::where('title', 'Cybersecurity fundamentals check')->first();
        $this->assertNotNull($exam);
        $this->assertTrue((bool) $exam->is_published);
        $this->assertSame($training->id, $exam->examinable_id);
        $this->assertSame($course->id, $exam->prerequisite_course_id);
        $this->assertSame(5, ExamQuestion::where('exam_id', $exam->id)->count());
        $this->assertSame(1, Exam::where('title', 'Cybersecurity fundamentals check')->count());
    }
}
