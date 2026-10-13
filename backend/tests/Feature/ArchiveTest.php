<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->admin->assignRole('Admin');
        $this->employee = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => 'password']);
        $this->employee->assignRole('Employee');
    }

    public function test_archive_hides_from_list_and_show_until_restored(): void
    {
        $dept = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/departments/{$dept->id}/archive", ['reason' => 'Merged into Product'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/departments')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/departments/{$dept->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/departments?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $dept->id);
        $this->withToken($token)->getJson('/api/departments?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/departments/{$dept->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/departments')->assertJsonCount(1, 'data');
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $dept = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/departments/{$dept->id}/archive")->assertForbidden();

        $dept->archive($this->admin);
        $this->withToken($token)->postJson("/api/departments/{$dept->id}/restore")->assertForbidden();
    }

    public function test_archived_audit_entries_name_the_action(): void
    {
        $dept = Department::create(['name' => 'HR', 'code' => 'HR']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/departments/{$dept->id}/archive", ['reason' => 'Merged'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'archived',
            'entity_type' => 'departments',
            'entity_id' => $dept->id,
        ]);
    }

    public function test_deleted_routes_are_gone(): void
    {
        $dept = Department::create(['name' => 'IT', 'code' => 'IT']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->deleteJson("/api/departments/{$dept->id}")->assertStatus(405);
        $this->assertDatabaseHas('departments', ['id' => $dept->id, 'archived_at' => null]);
    }
}
