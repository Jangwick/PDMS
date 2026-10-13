<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveGoalsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Department $department;
    private JobPosition $position;
    private Employee $owner;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->assignRole('Admin');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->owner = $this->employee('Goal Owner', 'owner@example.com', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@example.com', 'EMP-002');
    }

    public function test_archive_hides_goal_from_list_and_show_until_restored(): void
    {
        $goal = $this->goal($this->owner, 'Ship the portal');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/goals/{$goal->id}/archive", ['reason' => 'Project cancelled'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/goals')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/goals/{$goal->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/goals?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $goal->id);
        $this->withToken($token)->getJson('/api/goals?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/goals/{$goal->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/goals')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/goals/{$goal->id}")->assertOk();
    }

    public function test_archived_goal_cannot_be_updated(): void
    {
        $goal = $this->goal($this->owner, 'Ship the portal');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/goals/{$goal->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/goals/{$goal->id}", ['title' => 'Changed'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $goal = $this->goal($this->owner, 'Ship the portal');
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/goals/{$goal->id}/archive")->assertForbidden();

        $goal->archive($this->admin);
        $this->withToken($token)->postJson("/api/goals/{$goal->id}/restore")->assertForbidden();
    }

    public function test_archived_goals_are_excluded_from_the_summary(): void
    {
        $this->goal($this->owner, 'Active goal', 'active');
        $archived = $this->goal($this->otherEmployee, 'Done goal', 'completed');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/goals')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.completed', 1);

        $this->withToken($token)->postJson("/api/goals/{$archived->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/goals')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.completed', 0);
    }

    public function test_goal_whose_employee_is_archived_is_hidden_from_the_list(): void
    {
        $this->goal($this->owner, 'Orphaned-looking goal');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employees/{$this->owner->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/goals')->assertJsonCount(0, 'data');
    }

    private function employee(string $name, string $email, string $code): Employee
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->assignRole('Employee');

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function goal(Employee $employee, string $title, string $status = 'active'): Goal
    {
        return Goal::create([
            'title' => $title,
            'description' => $title.' description',
            'employee_id' => $employee->id,
            'manager_id' => $this->admin->id,
            'created_by' => $this->admin->id,
            'status' => $status,
            'weight' => 20,
        ]);
    }
}
