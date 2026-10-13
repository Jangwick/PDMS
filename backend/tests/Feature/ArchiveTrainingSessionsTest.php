<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveTrainingSessionsTest extends TestCase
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
        $training = $this->training('Safety 101');
        $session = $this->makeSession($training);
        $this->makeSession($training);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/training-sessions/{$session->id}/archive", ['reason' => 'Rescheduled'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/training-sessions')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/training-sessions/{$session->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/training-sessions?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $session->id);
        $this->withToken($token)->getJson('/api/training-sessions?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/training-sessions/{$session->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/training-sessions')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_session_returns_404(): void
    {
        $session = $this->makeSession($this->training('Safety 101'));
        $session->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/training-sessions/{$session->id}", ['status' => 'cancelled'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $session = $this->makeSession($this->training('Safety 101'));
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/training-sessions/{$session->id}/archive")->assertForbidden();

        $session->archive($this->admin);
        $this->withToken($token)->postJson("/api/training-sessions/{$session->id}/restore")->assertForbidden();
    }

    public function test_sessions_under_archived_training_stay_hidden(): void
    {
        $visible = $this->makeSession($this->training('Visible'));
        $hidden = $this->makeSession($this->training('Hidden'));
        $hidden->training->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/training-sessions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);
    }

    private function training(string $title): Training
    {
        return Training::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'trainer' => 'Trainer',
            'location' => 'HQ',
            'is_mandatory' => true,
        ]);
    }

    private function makeSession(Training $training): TrainingSession
    {
        return TrainingSession::create([
            'training_id' => $training->id,
            'start_time' => now()->addDay(),
            'end_time' => now()->addDay()->addHour(),
            'capacity' => 20,
            'status' => 'scheduled',
        ]);
    }
}
