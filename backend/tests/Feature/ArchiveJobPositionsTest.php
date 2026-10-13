<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveJobPositionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->assignRole('Admin');
        $this->employeeUser = User::factory()->create(['email' => 'viewer@example.com']);
        $this->employeeUser->assignRole('Employee');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
    }

    public function test_archive_hides_position_from_list_and_show_until_restored(): void
    {
        $position = $this->position('Engineer', 'ENG-1');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/job-positions/{$position->id}/archive", ['reason' => 'Role retired'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/job-positions')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/job-positions/{$position->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/job-positions?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $position->id);
        $this->withToken($token)->getJson('/api/job-positions?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/job-positions/{$position->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/job-positions')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/job-positions/{$position->id}")->assertOk();
    }

    public function test_archived_position_cannot_be_updated(): void
    {
        $position = $this->position('Engineer', 'ENG-1');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/job-positions/{$position->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/job-positions/{$position->id}", ['title' => 'Senior Engineer'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $position = $this->position('Engineer', 'ENG-1');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/job-positions/{$position->id}/archive")->assertForbidden();

        $position->archive($this->admin);
        $this->withToken($token)->postJson("/api/job-positions/{$position->id}/restore")->assertForbidden();
    }

    private function position(string $title, string $code): JobPosition
    {
        return JobPosition::create([
            'department_id' => $this->department->id,
            'title' => $title,
            'code' => $code,
            'is_active' => true,
        ]);
    }
}
