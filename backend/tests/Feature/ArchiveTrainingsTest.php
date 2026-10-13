<?php

namespace Tests\Feature;

use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveTrainingsTest extends TestCase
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
        $this->training('Leadership');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/archive", ['reason' => 'Program retired'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/trainings')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/trainings/{$training->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/trainings?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $training->id);
        $this->withToken($token)->getJson('/api/trainings?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/trainings/{$training->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/trainings')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_training_returns_404(): void
    {
        $training = $this->training('Safety 101');
        $training->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/trainings/{$training->id}", ['title' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $training = $this->training('Safety 101');
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/trainings/{$training->id}/archive")->assertForbidden();

        $training->archive($this->admin);
        $this->withToken($token)->postJson("/api/trainings/{$training->id}/restore")->assertForbidden();
    }

    public function test_archived_training_hides_its_sessions_endpoint(): void
    {
        $training = $this->training('Safety 101');
        $this->makeSession($training);
        $training->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson("/api/trainings/{$training->id}/sessions")->assertNotFound();
    }

    public function test_adding_session_to_archived_training_returns_422(): void
    {
        $training = $this->training('Safety 101');
        $training->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/sessions", [
                'start_time' => now()->toDateTimeString(),
                'end_time' => now()->addHour()->toDateTimeString(),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This training is archived.');
    }

    public function test_session_archives_and_restores_via_nested_route(): void
    {
        $training = $this->training('Safety 101');
        $session = $this->makeSession($training);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/sessions/{$session->id}/archive", ['reason' => 'Rescheduled'])
            ->assertOk();

        $this->withToken($token)->getJson("/api/training-sessions/{$session->id}")->assertNotFound();
        $this->assertNotNull(TrainingSession::withArchived()->find($session->id)->archived_at);

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/sessions/{$session->id}/restore")
            ->assertOk();

        $this->withToken($token)->getJson("/api/training-sessions/{$session->id}")->assertOk();
    }

    public function test_nested_session_archive_404s_across_trainings(): void
    {
        $training = $this->training('Safety 101');
        $session = $this->makeSession($this->training('Leadership'));
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/sessions/{$session->id}/archive")
            ->assertNotFound();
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
