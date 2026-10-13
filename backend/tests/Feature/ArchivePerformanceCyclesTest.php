<?php

namespace Tests\Feature;

use App\Models\PerformanceCycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchivePerformanceCyclesTest extends TestCase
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

    public function test_archive_hides_cycle_from_list_and_show_until_restored(): void
    {
        $cycle = $this->cycle('H1 2026');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/performance-cycles/{$cycle->id}/archive", ['reason' => 'Cycle replaced'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/performance-cycles')->assertJsonPath('total', 0);
        $this->withToken($token)->getJson("/api/performance-cycles/{$cycle->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/performance-cycles?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $cycle->id);
        $this->withToken($token)->getJson('/api/performance-cycles?archived=all')
            ->assertOk()->assertJsonPath('total', 1);

        $this->withToken($token)->postJson("/api/performance-cycles/{$cycle->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/performance-cycles')->assertJsonPath('total', 1);
        $this->withToken($token)->getJson("/api/performance-cycles/{$cycle->id}")->assertOk();
    }

    public function test_archived_cycle_cannot_be_updated(): void
    {
        $cycle = $this->cycle('H1 2026');
        $cycle->archive($this->admin);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->putJson("/api/performance-cycles/{$cycle->id}", ['name' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore_cycles(): void
    {
        $cycle = $this->cycle('H1 2026');
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/performance-cycles/{$cycle->id}/archive")->assertForbidden();

        $cycle->archive($this->admin);
        $this->withToken($token)->postJson("/api/performance-cycles/{$cycle->id}/restore")->assertForbidden();
    }

    private function cycle(string $name): PerformanceCycle
    {
        return PerformanceCycle::create([
            'name' => $name,
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'status' => 'active',
            'created_by' => $this->admin->id,
        ]);
    }
}
