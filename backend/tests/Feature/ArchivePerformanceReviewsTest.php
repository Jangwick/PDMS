<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchivePerformanceReviewsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Employee $employee;
    private PerformanceCycle $cycle;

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
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
        $this->cycle = PerformanceCycle::create([
            'name' => 'H1 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_archive_hides_review_from_list_and_show_until_restored(): void
    {
        $review = $this->review();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/performance-reviews/{$review->id}/archive", ['reason' => 'Duplicate'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/performance-reviews')->assertJsonPath('total', 0);
        $this->withToken($token)->getJson("/api/performance-reviews/{$review->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/performance-reviews?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $review->id);
        $this->withToken($token)->getJson('/api/performance-reviews?archived=all')
            ->assertOk()->assertJsonPath('total', 1);

        $this->withToken($token)->postJson("/api/performance-reviews/{$review->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/performance-reviews')->assertJsonPath('total', 1);
    }

    public function test_review_hides_when_its_employee_or_cycle_is_archived(): void
    {
        $this->review();
        $token = $this->admin->createToken('api')->plainTextToken;

        // Through the API, not model calls: the list is response-cached and only a write flushes it.
        $this->withToken($token)->postJson("/api/employees/{$this->employee->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/performance-reviews')->assertJsonPath('total', 0);
        $this->withToken($token)->postJson("/api/employees/{$this->employee->id}/restore")->assertOk();

        $this->withToken($token)->postJson("/api/performance-cycles/{$this->cycle->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/performance-reviews')->assertJsonPath('total', 0);
        $this->withToken($token)->postJson("/api/performance-cycles/{$this->cycle->id}/restore")->assertOk();

        $this->withToken($token)->getJson('/api/performance-reviews')->assertJsonPath('total', 1);
    }

    public function test_archived_review_cannot_be_updated(): void
    {
        $review = $this->review();
        $review->archive($this->admin);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->putJson("/api/performance-reviews/{$review->id}", ['summary' => 'Changed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore_reviews(): void
    {
        $review = $this->review();
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/performance-reviews/{$review->id}/archive")->assertForbidden();

        $review->archive($this->admin);
        $this->withToken($token)->postJson("/api/performance-reviews/{$review->id}/restore")->assertForbidden();
    }

    private function review(): PerformanceReview
    {
        return PerformanceReview::create([
            'performance_cycle_id' => $this->cycle->id,
            'employee_id' => $this->employee->id,
            'manager_id' => $this->admin->id,
            'status' => 'pending',
        ]);
    }
}
