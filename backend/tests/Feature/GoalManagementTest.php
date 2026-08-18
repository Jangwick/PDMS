<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\GoalAssignee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GoalManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $owner;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Manager', 'manager@example.com');
        $this->owner = $this->employee('Goal Owner', 'owner@example.com', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@example.com', 'EMP-002');
    }

    public function test_employee_only_sees_owned_or_assigned_goals(): void
    {
        $owned = $this->goal($this->owner, 'Owned goal');
        $assigned = $this->goal($this->otherEmployee, 'Assigned goal');
        GoalAssignee::create(['goal_id' => $assigned->id, 'employee_id' => $this->owner->id, 'contribution' => 25]);
        $this->goal($this->otherEmployee, 'Private goal');

        $response = $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->getJson('/api/goals');

        $response->assertOk()->assertJsonPath('total', 2);
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($owned->id));
        $this->assertTrue($ids->contains($assigned->id));
    }

    public function test_manager_can_filter_goals_and_receives_visible_summary(): void
    {
        $overdue = $this->goal($this->owner, 'Overdue migration', 'active', now()->subDay()->toDateString());
        $this->goal($this->otherEmployee, 'Completed migration', 'completed', now()->subDay()->toDateString());
        $this->goal($this->owner, 'Future planning', 'active', now()->addMonth()->toDateString());

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/goals?search=migration&deadline=overdue');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $overdue->id)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.overdue', 1);
    }

    public function test_employee_creation_is_forced_to_their_own_profile(): void
    {
        $response = $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->postJson('/api/goals', [
                'title' => 'My development goal',
                'employee_id' => $this->otherEmployee->id,
                'status' => 'active',
                'weight' => 20,
            ]);

        $response->assertCreated()->assertJsonPath('employee_id', $this->owner->id);
        $this->assertDatabaseHas('goals', ['title' => 'My development goal', 'employee_id' => $this->owner->id]);
    }

    public function test_employee_cannot_modify_or_delete_another_employees_goal(): void
    {
        $goal = $this->goal($this->otherEmployee, 'Private goal');
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)->putJson('/api/goals/'.$goal->id, ['title' => 'Changed'])->assertForbidden();
        $this->withToken($token)->deleteJson('/api/goals/'.$goal->id)->assertForbidden();
        $this->assertDatabaseHas('goals', ['id' => $goal->id, 'title' => 'Private goal']);
    }

    public function test_progress_updates_use_employee_identity_and_keep_status_consistent(): void
    {
        $goal = $this->goal($this->owner, 'Progress goal', 'active');
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/goals/'.$goal->id.'/updates', [
            'employee_id' => $this->otherEmployee->id,
            'progress_percent' => 100,
            'note' => 'Done',
        ])->assertCreated()->assertJsonPath('employee_id', $this->owner->id);

        $this->assertDatabaseHas('goals', ['id' => $goal->id, 'status' => 'completed']);

        $this->withToken($token)->postJson('/api/goals/'.$goal->id.'/updates', [
            'progress_percent' => 80,
            'note' => 'Correction',
        ])->assertCreated();

        $this->assertDatabaseHas('goals', ['id' => $goal->id, 'status' => 'active']);
        $this->assertDatabaseCount('goal_updates', 2);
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

    private function goal(Employee $employee, string $title, string $status = 'active', ?string $dueDate = null): Goal
    {
        return Goal::create([
            'title' => $title,
            'description' => $title.' description',
            'employee_id' => $employee->id,
            'manager_id' => $this->manager->id,
            'created_by' => $this->manager->id,
            'status' => $status,
            'due_date' => $dueDate,
            'weight' => 20,
        ]);
    }
}
