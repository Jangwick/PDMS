<?php

namespace Tests\Feature;

use App\Models\RecognitionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveRecognitionCategoriesTest extends TestCase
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
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'description' => 'Working together', 'points' => 5]);
        RecognitionCategory::create(['name' => 'Excellence', 'description' => 'Above and beyond', 'points' => 10]);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/recognition-categories/{$category->id}/archive", ['reason' => 'Merged into Excellence'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/recognition-categories')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/recognition-categories/{$category->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/recognition-categories?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $category->id);
        $this->withToken($token)->getJson('/api/recognition-categories?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/recognition-categories/{$category->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/recognition-categories')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_category_returns_404(): void
    {
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'points' => 5]);
        $category->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/recognition-categories/{$category->id}", ['name' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'points' => 5]);
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/recognition-categories/{$category->id}/archive")->assertForbidden();

        $category->archive($this->admin);
        $this->withToken($token)->postJson("/api/recognition-categories/{$category->id}/restore")->assertForbidden();
    }
}
