<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $systemAdmin;
    private User $manager;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->systemAdmin = User::factory()->create(['email' => 'system.admin@example.com']);
        $this->systemAdmin->assignRole('Admin');

        $this->manager = User::factory()->create(['email' => 'manager@example.com']);
        $this->manager->assignRole('Admin');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $user = User::factory()->create(['email' => 'employee@example.com']);
        $user->assignRole('Employee');
        $this->employee = Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    public function test_system_admin_can_list_audit_logs(): void
    {
        $token = $this->systemAdmin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonPath('summary', fn ($s) => is_array($s));
    }

    public function test_non_admin_cannot_list_audit_logs(): void
    {
        $token = $this->employee->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/audit-logs')
            ->assertForbidden();
    }

    public function test_creating_an_employee_creates_audit_log(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/employees', [
                'name' => 'Test User',
                'email' => 'test.employee@example.com',
                'password' => 'password123!',
                'role' => 'Employee',
                'department_id' => $this->department->id,
                'job_position_id' => $this->position->id,
                'employee_code' => 'EMP-002',
                'hire_date' => '2024-02-01',
                'status' => 'active',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'employees',
            'action' => 'created',
            'status' => 'success',
        ]);
    }

    public function test_viewing_a_page_creates_read_audit_log(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/employees')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'entity_type' => 'employees',
            'action' => 'GET api/employees',
            'status' => 'success',
        ]);
    }

    public function test_a_request_stopped_before_the_controller_is_still_audited(): void
    {
        $token = $this->systemAdmin->createToken('api')->plainTextToken;

        // The session does not exist, so route model binding answers 404 before the audit middleware's handle().
        $this->withToken($token)->deleteJson('/api/trainings/1/sessions/999')->assertNotFound();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->systemAdmin->id,
            'method' => 'DELETE',
            'status' => 'failure',
        ]);
    }

    public function test_failed_login_is_logged(): void
    {
        $this->postJson('/api/login', [
            'email' => 'employee@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'failed_login',
            'status' => 'failure',
        ]);
    }
}
