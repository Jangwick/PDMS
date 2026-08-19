<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuccessionPlanningTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $owner;
    private Employee $candidate;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineering Manager', 'code' => 'ENG-MGR']);
        $this->manager = $this->userWithRole('Manager', 'manager@example.com');
        $this->owner = $this->employee('Owner', 'owner@example.com', 'EMP-001');
        $this->candidate = $this->employee('Candidate', 'candidate@example.com', 'EMP-002');
    }

    public function test_manager_can_list_and_filter_succession_positions_with_summary(): void
    {
        $this->position('Senior Engineer', true, 'active');
        $this->position('Senior Engineer', false, 'active');

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/succession-positions?is_critical=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.critical', 1);
    }

    public function test_employee_can_view_positions_but_cannot_create(): void
    {
        $this->position('Senior Engineer', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/succession-positions')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/succession-positions', ['job_position_id' => $this->position->id])
            ->assertForbidden();
    }

    public function test_manager_can_add_and_remove_successor_candidate(): void
    {
        $position = $this->position('Senior Engineer', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/successors', [
                'succession_position_id' => $position->id,
                'employee_id' => $this->candidate->id,
                'readiness_level' => 'high_potential',
            ])
            ->assertCreated()
            ->assertJsonPath('readiness_level', 'high_potential');

        $this->withToken($token)
            ->getJson('/api/successors')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.high_potential', 1);

        $successor = SuccessorPool::first();
        $this->withToken($token)
            ->deleteJson("/api/successors/{$successor->id}")
            ->assertOk();
    }

    public function test_employee_cannot_add_successor_candidate(): void
    {
        $position = $this->position('Senior Engineer', true);

        $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->postJson('/api/successors', [
                'succession_position_id' => $position->id,
                'employee_id' => $this->candidate->id,
            ])
            ->assertForbidden();
    }

    public function test_is_critical_is_persisted_on_position(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/succession-positions', [
                'job_position_id' => $this->position->id,
                'is_critical' => true,
                'urgency' => 'critical',
            ])
            ->assertCreated()
            ->assertJsonPath('is_critical', true)
            ->assertJsonPath('urgency', 'critical');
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

    private function position(string $title, bool $isCritical, string $status = 'active'): SuccessionPosition
    {
        $jobPosition = $this->position;

        return SuccessionPosition::create([
            'job_position_id' => $jobPosition->id,
            'is_critical' => $isCritical,
            'status' => $status,
            'urgency' => 'medium',
            'notes' => 'Plan for '.$title,
            'target_date' => '2026-12-31',
        ]);
    }
}
