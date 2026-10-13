<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * List endpoints are response-cached (cache.api). A write anywhere in the API
 * has to be visible in the very next list read.
 */
class ApiCacheInvalidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
    }

    public function test_an_archived_training_session_is_gone_from_the_cached_training_list(): void
    {
        $training = Training::create(['title' => 'Stress Management', 'description' => '', 'trainer' => 'Karen Lee', 'location' => 'Online', 'is_mandatory' => false]);
        $session = TrainingSession::create(['training_id' => $training->id, 'start_time' => '2026-08-07 09:00:00', 'end_time' => '2026-08-07 11:00:00', 'status' => 'scheduled']);

        $this->actingAs($this->admin)->getJson('/api/trainings')->assertOk()->assertJsonCount(1, 'data.0.sessions');

        $this->actingAs($this->admin)->postJson("/api/trainings/{$training->id}/sessions/{$session->id}/archive")->assertOk();

        $this->actingAs($this->admin)->getJson('/api/trainings')->assertOk()->assertJsonCount(0, 'data.0.sessions');
    }

    public function test_writes_in_other_modules_are_visible_in_their_cached_lists(): void
    {
        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);

        $this->actingAs($this->admin)->getJson('/api/departments')->assertOk()->assertJsonFragment(['name' => 'Engineering']);

        $this->actingAs($this->admin)->putJson("/api/departments/{$department->id}", ['name' => 'Platform', 'code' => 'ENG'])->assertOk();
        $this->actingAs($this->admin)->getJson('/api/departments')->assertOk()->assertJsonFragment(['name' => 'Platform'])->assertJsonMissing(['name' => 'Engineering']);

        $this->actingAs($this->admin)->postJson("/api/departments/{$department->id}/archive")->assertOk();
        $this->actingAs($this->admin)->getJson('/api/departments')->assertOk()->assertJsonMissing(['name' => 'Platform']);
    }
}
