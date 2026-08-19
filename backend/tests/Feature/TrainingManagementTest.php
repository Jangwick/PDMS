<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TrainingManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $owner;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Manager', 'manager@example.com');
        $this->owner = $this->employee('Training Owner', 'owner@example.com', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@example.com', 'EMP-002');
    }

    public function test_manager_can_list_and_filter_trainings_with_summary(): void
    {
        $this->training('Safety 101', true);
        $this->training('Leadership', true);
        $this->training('Wellness', false);

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/trainings?is_mandatory=1');

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.mandatory', 2)
            ->assertJsonPath('summary.optional', 0);
    }

    public function test_employee_can_view_trainings_but_cannot_create(): void
    {
        $this->training('Safety 101', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/trainings')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/trainings', ['title' => 'Unauthorized'])
            ->assertForbidden();
    }

    public function test_manager_can_manage_sessions_and_see_summary(): void
    {
        $training = $this->training('Safety 101', true);
        $this->trainingSession($training, 'scheduled');
        $this->trainingSession($training, 'completed');

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/training-sessions');

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.scheduled', 1)
            ->assertJsonPath('summary.completed', 1);
    }

    public function test_manager_can_mark_attendance_and_session_includes_it(): void
    {
        $training = $this->training('Safety 101', true);
        $session = $this->trainingSession($training, 'completed');
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/training-sessions/{$session->id}/attendance", [
                'employee_id' => $this->owner->id,
                'status' => 'present',
                'notes' => 'On time',
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'present');

        $this->withToken($token)
            ->getJson("/api/trainings/{$training->id}/sessions")
            ->assertOk()
            ->assertJsonPath('0.attendances.0.employee_id', $this->owner->id);
    }

    public function test_employee_cannot_create_training_or_session(): void
    {
        $training = $this->training('Safety 101', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/trainings', ['title' => 'Unauthorized'])
            ->assertForbidden();

        $this->withToken($token)
            ->postJson("/api/trainings/{$training->id}/sessions", [
                'start_time' => now()->toDateTimeString(),
                'end_time' => now()->addHour()->toDateTimeString(),
            ])
            ->assertForbidden();
    }

    public function test_employee_can_view_sessions(): void
    {
        $training = $this->training('Safety 101', true);
        $this->trainingSession($training, 'scheduled');

        $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->getJson('/api/training-sessions')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code): Employee
    {
        $user = $this->userWithRole('Employee', $email);
        $user->update(['name' => $name]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function training(string $title, bool $isMandatory): Training
    {
        return Training::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'trainer' => 'Trainer',
            'location' => 'HQ',
            'is_mandatory' => $isMandatory,
        ]);
    }

    private function trainingSession(Training $training, string $status): TrainingSession
    {
        return TrainingSession::create([
            'training_id' => $training->id,
            'start_time' => now()->subDay(),
            'end_time' => now()->subDay()->addHour(),
            'capacity' => 20,
            'status' => $status,
        ]);
    }
}
