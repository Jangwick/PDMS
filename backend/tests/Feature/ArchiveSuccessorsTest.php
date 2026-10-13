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

class ArchiveSuccessorsTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private SuccessionPosition $successionPosition;
    private User $admin;
    private User $employeeUser;
    private Employee $candidate;
    private Employee $otherCandidate;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineering Manager', 'code' => 'ENG-MGR']);
        $this->admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->employeeUser = $this->userWithRole('Employee', 'emp@example.com');
        $this->candidate = $this->employee('Candidate', 'candidate@example.com', 'EMP-001');
        $this->otherCandidate = $this->employee('Other', 'other@example.com', 'EMP-002');
        $this->successionPosition = SuccessionPosition::create([
            'job_position_id' => $this->position->id,
            'is_critical' => true,
            'status' => 'active',
            'urgency' => 'medium',
            'notes' => 'Plan for the role',
            'target_date' => '2026-12-31',
        ]);
    }

    public function test_archive_hides_from_list_and_show_until_restored(): void
    {
        $successor = $this->successor($this->candidate);
        $this->successor($this->otherCandidate);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/successors/{$successor->id}/archive", ['reason' => 'Left the company'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/successors')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/successors/{$successor->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/successors?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $successor->id);
        $this->withToken($token)->getJson('/api/successors?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/successors/{$successor->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/successors')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_successor_returns_404(): void
    {
        $successor = $this->successor($this->candidate);
        $successor->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/successors/{$successor->id}", ['readiness_level' => 'ready'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $successor = $this->successor($this->candidate);
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/successors/{$successor->id}/archive")->assertForbidden();

        $successor->archive($this->admin);
        $this->withToken($token)->postJson("/api/successors/{$successor->id}/restore")->assertForbidden();
    }

    public function test_remove_candidate_archives_the_pool_row(): void
    {
        $successor = $this->successor($this->candidate);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->deleteJson("/api/successors/candidate/{$successor->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Successor candidate removed from the pool.');

        // The row survives, just archived: gone from default queries, present with archived.
        $this->assertNull(SuccessorPool::find($successor->id));
        $this->assertNotNull(SuccessorPool::withArchived()->find($successor->id)?->archived_at);
        $this->assertDatabaseHas('successor_pools', ['id' => $successor->id]);
    }

    public function test_cannot_add_candidate_to_archived_position(): void
    {
        $this->successionPosition->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/successors/candidate', [
                'succession_position_id' => $this->successionPosition->id,
                'employee_id' => $this->candidate->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This succession position is archived.');
    }

    public function test_pool_rows_under_archived_position_stay_hidden(): void
    {
        $this->successor($this->candidate);
        $this->successionPosition->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/successors')->assertJsonCount(0, 'data');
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

    private function successor(Employee $employee): SuccessorPool
    {
        return SuccessorPool::create([
            'succession_position_id' => $this->successionPosition->id,
            'employee_id' => $employee->id,
            'readiness_level' => 'ready',
            'status' => 'active',
            'added_by' => $this->admin->id,
        ]);
    }
}
