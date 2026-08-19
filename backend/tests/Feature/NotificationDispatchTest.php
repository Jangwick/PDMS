<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Notification;
use App\Models\PerformanceCycle;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationDispatchTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Manager', 'manager@example.com');
    }

    public function test_creating_performance_review_sends_notification_to_employee(): void
    {
        $employee = $this->employee('Review Owner', 'owner@example.com', 'EMP-001');
        $cycle = PerformanceCycle::create([
            'name' => 'Q3 2026',
            'start_date' => '2026-07-01',
            'end_date' => '2026-09-30',
            'status' => 'active',
            'created_by' => $this->manager->id,
        ]);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->postJson('/api/performance-reviews', [
                'performance_cycle_id' => $cycle->id,
                'employee_id' => $employee->id,
                'manager_id' => $this->manager->id,
                'status' => 'pending',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $employee->user_id,
            'type' => 'performance_review_created',
            'title' => 'Performance review scheduled',
        ]);
    }

    public function test_creating_recognition_sends_notification_to_recipient(): void
    {
        $from = $this->employee('From Employee', 'from@example.com', 'EMP-002');
        $to = $this->employee('To Employee', 'to@example.com', 'EMP-003');
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'description' => 'Teamwork']);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->postJson('/api/recognitions', [
                'from_employee_id' => $from->id,
                'to_employee_id' => $to->id,
                'recognition_category_id' => $category->id,
                'title' => 'Great job',
                'description' => 'Well done',
                'points' => 10,
                'status' => 'approved',
                'recognized_at' => now()->toDateString(),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $to->user_id,
            'type' => 'recognition_received',
            'title' => 'You received recognition',
        ]);
    }

    public function test_enrolling_employee_in_course_sends_notification(): void
    {
        $employee = $this->employee('Learner', 'learner@example.com', 'EMP-004');
        $course = Course::create([
            'title' => 'Leadership Essentials',
            'description' => 'Leadership course',
            'category' => 'Soft Skills',
            'duration_minutes' => 60,
            'is_published' => true,
            'created_by' => $this->manager->id,
        ]);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $employee->id,
                'course_id' => $course->id,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $employee->user_id,
            'type' => 'course_enrolled',
            'title' => 'Enrolled in course',
        ]);
    }

    public function test_marking_training_attendance_sends_notification_to_employee(): void
    {
        $employee = $this->employee('Trainee', 'trainee@example.com', 'EMP-005');
        $training = Training::create([
            'title' => 'Safety Training',
            'description' => 'Safety',
            'trainer' => 'Trainer',
            'location' => 'HQ',
            'is_mandatory' => true,
        ]);
        $session = TrainingSession::create([
            'training_id' => $training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHour(),
            'capacity' => 20,
            'status' => 'scheduled',
        ]);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->postJson("/api/training-sessions/{$session->id}/attendance", [
                'employee_id' => $employee->id,
                'status' => 'present',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $employee->user_id,
            'type' => 'training_attendance_marked',
            'title' => 'Training attendance recorded',
        ]);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code): Employee
    {
        $user = $this->userWithRole('Employee', $email);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }
}
