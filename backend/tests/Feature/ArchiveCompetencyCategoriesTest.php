<?php

namespace Tests\Feature;

use App\Models\CompetencyCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveCompetencyCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;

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
    }

    public function test_archive_hides_category_from_list_and_show_until_restored(): void
    {
        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/competency-categories/{$category->id}/archive", ['reason' => 'Merged'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/competency-categories')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/competency-categories/{$category->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/competency-categories?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $category->id);
        $this->withToken($token)->getJson('/api/competency-categories?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/competency-categories/{$category->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/competency-categories')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/competency-categories/{$category->id}")->assertOk();
    }

    public function test_archived_category_cannot_be_updated(): void
    {
        $category = CompetencyCategory::create(['name' => 'Technical']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-categories/{$category->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/competency-categories/{$category->id}", ['name' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $category = CompetencyCategory::create(['name' => 'Technical']);
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-categories/{$category->id}/archive")->assertForbidden();

        $category->archive($this->admin);
        $this->withToken($token)->postJson("/api/competency-categories/{$category->id}/restore")->assertForbidden();
    }

    public function test_archived_categories_are_excluded_from_the_summary(): void
    {
        $first = CompetencyCategory::create(['name' => 'Technical']);
        CompetencyCategory::create(['name' => 'Soft Skills']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/competency-categories')
            ->assertJsonPath('summary.total', 2);

        $this->withToken($token)->postJson("/api/competency-categories/{$first->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/competency-categories')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1);
    }
}
