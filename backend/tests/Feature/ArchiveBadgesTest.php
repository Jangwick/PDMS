<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveBadgesTest extends TestCase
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
        $badge = Badge::create(['name' => 'Star', 'description' => 'Great work', 'points' => 10]);
        Badge::create(['name' => 'Mentor', 'description' => 'Helps others grow', 'points' => 15]);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/badges/{$badge->id}/archive", ['reason' => 'Retired award'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/badges')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/badges/{$badge->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/badges?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $badge->id);
        $this->withToken($token)->getJson('/api/badges?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/badges/{$badge->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/badges')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_badge_returns_404(): void
    {
        $badge = Badge::create(['name' => 'Star', 'points' => 10]);
        $badge->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/badges/{$badge->id}", ['name' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $badge = Badge::create(['name' => 'Star', 'points' => 10]);
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/badges/{$badge->id}/archive")->assertForbidden();

        $badge->archive($this->admin);
        $this->withToken($token)->postJson("/api/badges/{$badge->id}/restore")->assertForbidden();
    }
}
