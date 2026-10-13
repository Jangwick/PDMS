<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveEmployeesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Department $department;
    private JobPosition $position;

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

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
    }

    public function test_archive_hides_employee_from_list_and_show_until_restored(): void
    {
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/employees/{$employee->id}/archive", ['reason' => 'Left the company'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/employees')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/employees/{$employee->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/employees?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $employee->id);
        $this->withToken($token)->getJson('/api/employees?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/employees/{$employee->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/employees')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/employees/{$employee->id}")->assertOk();
    }

    public function test_archived_employee_cannot_be_updated(): void
    {
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employees/{$employee->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/employees/{$employee->id}", ['status' => 'inactive'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employees/{$employee->id}/archive")->assertForbidden();

        $employee->archive($this->admin);
        $this->withToken($token)->postJson("/api/employees/{$employee->id}/restore")->assertForbidden();
    }

    public function test_archived_employees_are_excluded_from_the_summary(): void
    {
        $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $bob = $this->employee('Bob Engineer', 'bob@example.com', 'EMP-002', 'inactive');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/employees')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 1);

        $this->withToken($token)->postJson("/api/employees/{$bob->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/employees')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 0);
    }

    public function test_export_excludes_archived_employees_by_default(): void
    {
        $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $dropped = $this->employee('Bob Engineer', 'bob@example.com', 'EMP-002');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employees/{$dropped->id}/archive")->assertOk();

        $response = $this->withToken($token)->get('/api/employees/export');
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('EMP-001', $content);
        $this->assertStringNotContainsString('EMP-002', $content);
    }

    public function test_archiving_employee_deactivates_the_linked_login(): void
    {
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employees/{$employee->id}/archive")->assertOk();

        // Deactivated account: signing in answers 403, not "wrong credentials".
        $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'password'])
            ->assertForbidden()
            ->assertJsonPath('message', 'This account is deactivated.');

        // A wrong password still fails the usual way — the 403 is only for real holders.
        $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'nope'])
            ->assertUnauthorized();

        $this->withToken($token)->postJson("/api/employees/{$employee->id}/restore")->assertOk();
        $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => 'password'])->assertOk();
    }

    private function employee(string $name, string $email, string $code, string $status = 'active'): Employee
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->assignRole('Employee');

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => $status,
        ]);
    }
}
