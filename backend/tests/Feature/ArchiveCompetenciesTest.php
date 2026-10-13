<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveCompetenciesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private CompetencyCategory $category;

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

        $this->category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
    }

    public function test_archive_hides_competency_from_list_and_show_until_restored(): void
    {
        $competency = $this->competency('Laravel');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/competencies/{$competency->id}/archive", ['reason' => 'Outdated skill'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/competencies')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/competencies/{$competency->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/competencies?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $competency->id);
        $this->withToken($token)->getJson('/api/competencies?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/competencies/{$competency->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/competencies')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/competencies/{$competency->id}")->assertOk();
    }

    public function test_archived_competency_cannot_be_updated(): void
    {
        $competency = $this->competency('Laravel');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competencies/{$competency->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/competencies/{$competency->id}", ['name' => 'Laravel 12'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $competency = $this->competency('Laravel');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competencies/{$competency->id}/archive")->assertForbidden();

        $competency->archive($this->admin);
        $this->withToken($token)->postJson("/api/competencies/{$competency->id}/restore")->assertForbidden();
    }

    public function test_archived_competencies_are_excluded_from_the_summary(): void
    {
        $this->competency('Laravel');
        $legacy = $this->competency('Legacy Tool', false);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competencies/{$legacy->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/competencies')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 0);
    }

    public function test_competency_cannot_be_created_or_moved_into_an_archived_category(): void
    {
        $competency = $this->competency('Laravel');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-categories/{$this->category->id}/archive")->assertOk();

        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'New Skill',
        ])->assertUnprocessable()->assertJsonPath('message', 'This category is archived.');

        $this->withToken($token)->putJson("/api/competencies/{$competency->id}", [
            'competency_category_id' => $this->category->id,
        ])->assertUnprocessable()->assertJsonPath('message', 'This category is archived.');
    }

    public function test_competency_whose_category_is_archived_is_hidden_from_the_list(): void
    {
        $this->competency('Laravel');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-categories/{$this->category->id}/archive")->assertOk();

        // The competency itself is not archived — its parent is — so the row cannot render a category.
        $this->withToken($token)->getJson('/api/competencies')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson('/api/competencies?archived=all')
            ->assertOk()->assertJsonCount(0, 'data');
    }

    private function competency(string $name, bool $isActive = true): Competency
    {
        return Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => $name,
            'description' => 'Description for '.$name,
            'proficiency_levels' => ['Beginner', 'Intermediate', 'Advanced'],
            'is_active' => $isActive,
        ]);
    }
}
