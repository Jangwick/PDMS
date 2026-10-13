<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $engineering;
    private Department $sales;
    private JobPosition $engineer;
    private JobPosition $salesRep;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->engineering = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->sales = Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $this->engineer = JobPosition::create(['department_id' => $this->engineering->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->salesRep = JobPosition::create(['department_id' => $this->sales->id, 'title' => 'Sales Representative', 'code' => 'SAL-1']);
    }

    public function test_employee_directory_combines_filters_and_returns_summary(): void
    {
        $viewer = $this->userWithRole('Employee', 'viewer@example.com');
        $match = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001', $this->engineering, $this->engineer, 'active');
        $this->employee('Bob Sales', 'bob@example.com', 'EMP-002', $this->sales, $this->salesRep, 'inactive');

        $response = $this->withToken($viewer->createToken('api')->plainTextToken)
            ->getJson('/api/employees?search=Alice&department_id='.$this->engineering->id.'&status=active');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 1)
            ->assertJsonPath('summary.terminated', 0);
    }

    public function test_regular_employee_cannot_bulk_update_status(): void
    {
        $viewer = $this->userWithRole('Employee', 'viewer@example.com');
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001', $this->engineering, $this->engineer, 'active');

        $this->withToken($viewer->createToken('api')->plainTextToken)
            ->patchJson('/api/employees/bulk-status', [
                'employee_ids' => [$employee->id],
                'status' => 'inactive',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'status' => 'active']);
    }

    public function test_hr_admin_can_bulk_update_employee_statuses(): void
    {
        $admin = $this->userWithRole('Admin', 'admin@example.com');
        $first = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001', $this->engineering, $this->engineer, 'active');
        $second = $this->employee('Bob Sales', 'bob@example.com', 'EMP-002', $this->sales, $this->salesRep, 'active');

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->patchJson('/api/employees/bulk-status', [
                'employee_ids' => [$first->id, $second->id],
                'status' => 'inactive',
            ])
            ->assertOk()
            ->assertJsonPath('updated', 2);

        $this->assertDatabaseHas('employees', ['id' => $first->id, 'status' => 'inactive']);
        $this->assertDatabaseHas('employees', ['id' => $second->id, 'status' => 'inactive']);
    }

    public function test_archiving_employee_also_deactivates_linked_user_account(): void
    {
        $admin = $this->userWithRole('Admin', 'admin@example.com');
        $employee = $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001', $this->engineering, $this->engineer, 'active');
        $userId = $employee->user_id;

        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson('/api/employees/'.$employee->id.'/archive')
            ->assertOk();

        // The rows stay — archive, not delete — but the login is deactivated.
        $this->assertNotNull(Employee::withArchived()->find($employee->id)->archived_at);
        $this->assertNotNull(User::withArchived()->find($userId)->archived_at);
    }

    public function test_csv_export_respects_employee_filters(): void
    {
        $admin = $this->userWithRole('Admin', 'admin@example.com');
        $this->employee('Alice Engineer', 'alice@example.com', 'EMP-001', $this->engineering, $this->engineer, 'active');
        $this->employee('=2+2', 'formula@example.com', 'EMP-003', $this->engineering, $this->engineer, 'active');
        $this->employee('Bob Sales', 'bob@example.com', 'EMP-002', $this->sales, $this->salesRep, 'inactive');

        $response = $this->withToken($admin->createToken('api')->plainTextToken)
            ->get('/api/employees/export?department_id='.$this->engineering->id);

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();

        $this->assertStringContainsString('Alice Engineer', $content);
        $this->assertStringContainsString('EMP-001', $content);
        $this->assertStringContainsString("'=2+2", $content);
        $this->assertStringNotContainsString('Bob Sales', $content);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code, Department $department, JobPosition $position, string $status): Employee
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->assignRole('Employee');

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => $status,
        ]);
    }
}
