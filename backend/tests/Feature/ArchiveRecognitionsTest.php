<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Recognition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveRecognitionsTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $admin;
    private User $employeeUser;
    private Employee $giver;
    private Employee $receiver;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->employeeUser = $this->userWithRole('Employee', 'emp@example.com');
        $this->giver = $this->employee('Giver', 'giver@example.com', 'EMP-001');
        $this->receiver = $this->employee('Receiver', 'receiver@example.com', 'EMP-002');
    }

    public function test_archive_hides_from_list_and_show_until_restored(): void
    {
        $recognition = $this->recognition();
        $this->recognition();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/recognitions/{$recognition->id}/archive", ['reason' => 'Duplicate grant'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/recognitions')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/recognitions/{$recognition->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/recognitions?archived=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $recognition->id);
        $this->withToken($token)->getJson('/api/recognitions?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->postJson("/api/recognitions/{$recognition->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/recognitions')->assertJsonCount(2, 'data');
    }

    public function test_update_on_archived_recognition_returns_404(): void
    {
        $recognition = $this->recognition();
        $recognition->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/recognitions/{$recognition->id}", ['title' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore(): void
    {
        $recognition = $this->recognition();
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/recognitions/{$recognition->id}/archive")->assertForbidden();

        $recognition->archive($this->admin);
        $this->withToken($token)->postJson("/api/recognitions/{$recognition->id}/restore")->assertForbidden();
    }

    public function test_recognition_hides_when_an_employee_is_archived(): void
    {
        $this->recognition();
        $this->receiver->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/recognitions')->assertJsonCount(0, 'data');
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

    private function recognition(): Recognition
    {
        return Recognition::create([
            'from_employee_id' => $this->giver->id,
            'to_employee_id' => $this->receiver->id,
            'title' => 'Great job',
            'description' => 'Well done',
            'points' => 10,
            'status' => 'approved',
            'recognized_at' => now(),
        ]);
    }
}
