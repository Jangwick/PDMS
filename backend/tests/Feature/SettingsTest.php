<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);
        $this->user->assignRole('Employee');
        $this->token = $this->user->createToken('api')->plainTextToken;
    }

    public function test_user_can_view_profile(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Old Name');
    }

    public function test_user_can_update_profile(): void
    {
        $this->withToken($this->token)
            ->putJson('/api/profile', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.com');

        $this->assertDatabaseHas('users', ['id' => $this->user->id, 'email' => 'new@example.com']);
    }

    public function test_user_can_change_password(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/change-password', [
                'current_password' => 'password',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Password changed successfully.');
    }

    public function test_change_password_fails_with_wrong_current_password(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/change-password', [
                'current_password' => 'wrong',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertUnprocessable();
    }
}
