<?php

namespace Tests\Feature;

use App\Models\CareerDevelopmentPlan;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveCareerPlansTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $admin;
    private User $employeeUser;
    private Employee $owner;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->employeeUser = $this->userWithRole('Employee', 'emp@example.com');
        $this->owner = $this->employee('Owner', 'owner@example.com', 'EMP-001');
    }

    public function test_archive_hides_from_list_and_show_until_restored(): void
    {
        $plan = $this->plan('Become a senior engineer');
        $this->plan('Learn a second stack');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/career-plans/{$plan->id}/archive", ['reason' => 'Employee left'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/career-plans')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/career-plans/{$plan->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/career-plans?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $plan->id);
        $this->withToken($token)->getJson('/api/career-plans?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/career-plans/{$plan->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/career-plans')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_plan_returns_404(): void
    {
        $plan = $this->plan('Become a senior engineer');
        $plan->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/career-plans/{$plan->id}", ['status' => 'completed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $plan = $this->plan('Become a senior engineer');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/career-plans/{$plan->id}/archive")->assertForbidden();

        $plan->archive($this->admin);
        $this->withToken($token)->postJson("/api/career-plans/{$plan->id}/restore")->assertForbidden();
    }

    public function test_plan_hides_when_its_employee_is_archived(): void
    {
        $this->plan('Become a senior engineer');
        $this->owner->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/career-plans')->assertJsonCount(0, 'data');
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
        $user->update(['name' => $name]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function plan(string $title): CareerDevelopmentPlan
    {
        return CareerDevelopmentPlan::create([
            'employee_id' => $this->owner->id,
            'title' => $title,
            'objectives' => 'Grow into the role',
            'target_job_position_id' => $this->position->id,
            'status' => 'active',
            'progress' => 10,
        ]);
    }
}
