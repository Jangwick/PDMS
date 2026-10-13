<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobPosition;
use App\Models\SuccessionPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveSuccessionPositionsTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $admin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineering Manager', 'code' => 'ENG-MGR']);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->admin->assignRole('Admin');
        $this->employee = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => 'password']);
        $this->employee->assignRole('Employee');
    }

    public function test_archive_hides_from_list_and_show_until_restored(): void
    {
        $position = $this->successionPosition();
        $this->successionPosition();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/succession-positions/{$position->id}/archive", ['reason' => 'Role dissolved'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/succession-positions')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/succession-positions/{$position->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/succession-positions?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $position->id);
        $this->withToken($token)->getJson('/api/succession-positions?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/succession-positions/{$position->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/succession-positions')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_position_returns_404(): void
    {
        $position = $this->successionPosition();
        $position->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/succession-positions/{$position->id}", ['status' => 'closed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $position = $this->successionPosition();
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/succession-positions/{$position->id}/archive")->assertForbidden();

        $position->archive($this->admin);
        $this->withToken($token)->postJson("/api/succession-positions/{$position->id}/restore")->assertForbidden();
    }

    private function successionPosition(): SuccessionPosition
    {
        return SuccessionPosition::create([
            'job_position_id' => $this->position->id,
            'is_critical' => true,
            'status' => 'active',
            'urgency' => 'medium',
            'notes' => 'Plan for the role',
            'target_date' => '2026-12-31',
        ]);
    }
}
