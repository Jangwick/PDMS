<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Feedback;
use App\Models\JobPosition;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveFeedbacksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private PerformanceReview $review;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->admin->assignRole('Admin');
        $this->employeeUser = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => 'password']);
        $this->employeeUser->assignRole('Employee');
        $employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
        $cycle = PerformanceCycle::create([
            'name' => 'H1 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
        $this->review = PerformanceReview::create([
            'performance_cycle_id' => $cycle->id,
            'employee_id' => $employee->id,
            'manager_id' => $this->admin->id,
            'status' => 'pending',
        ]);
    }

    public function test_archive_hides_feedback_from_list_and_show_until_restored(): void
    {
        $feedback = $this->feedback();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/feedbacks/{$feedback->id}/archive", ['reason' => 'Posted in error'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/feedbacks')->assertJsonPath('total', 0);
        $this->withToken($token)->getJson("/api/feedbacks/{$feedback->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/feedbacks?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $feedback->id);
        $this->withToken($token)->getJson('/api/feedbacks?archived=all')
            ->assertOk()->assertJsonPath('total', 1);

        $this->withToken($token)->postJson("/api/feedbacks/{$feedback->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/feedbacks')->assertJsonPath('total', 1);
    }

    public function test_feedback_hides_when_one_of_its_users_is_archived(): void
    {
        $this->feedback();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->employeeUser->archive($this->admin);
        $this->withToken($token)->getJson('/api/feedbacks')->assertJsonPath('total', 0);

        $this->employeeUser->restore();
        $this->withToken($token)->getJson('/api/feedbacks')->assertJsonPath('total', 1);
    }

    public function test_archived_feedback_cannot_be_updated(): void
    {
        $feedback = $this->feedback();
        $feedback->archive($this->admin);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->putJson("/api/feedbacks/{$feedback->id}", ['content' => 'Changed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore_feedback(): void
    {
        $feedback = $this->feedback();
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/feedbacks/{$feedback->id}/archive")->assertForbidden();

        $feedback->archive($this->admin);
        $this->withToken($token)->postJson("/api/feedbacks/{$feedback->id}/restore")->assertForbidden();
    }

    private function feedback(): Feedback
    {
        return Feedback::create([
            'performance_review_id' => $this->review->id,
            'from_user_id' => $this->admin->id,
            'to_user_id' => $this->employeeUser->id,
            'feedback_type' => 'positive',
            'content' => 'Great collaboration.',
            'is_anonymous' => false,
        ]);
    }
}
