<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KpiManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $engineering;
    private Department $hr;
    private User $manager;
    private User $employeeUser;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin', 'System Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->engineering = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->hr = Department::create(['name' => 'Human Resources', 'code' => 'HR']);
        $position = JobPosition::create([
            'department_id' => $this->engineering->id,
            'title' => 'Engineer',
            'code' => 'ENG-1',
        ]);

        $this->manager = User::factory()->create(['email' => 'manager@example.com']);
        $this->manager->assignRole('Manager');
        $this->employeeUser = User::factory()->create(['email' => 'employee@example.com']);
        $this->employeeUser->assignRole('Employee');
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $this->engineering->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    public function test_manager_can_search_filter_and_view_kpi_summary(): void
    {
        $quality = $this->kpi('Code Quality', $this->engineering, 95, true);
        $this->kpi('Hiring Velocity', $this->hr, 30, true);
        $this->kpi('Legacy Metric', $this->engineering, 10, false);
        KpiMeasurement::create([
            'kpi_id' => $quality->id,
            'employee_id' => $this->employee->id,
            'measured_value' => 90,
            'measured_at' => now(),
        ]);

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/kpis?search=quality&department_id='.$this->engineering->id.'&is_active=1');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Code Quality')
            ->assertJsonPath('data.0.latest_measurement.measured_value', '90.00')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.inactive', 1)
            ->assertJsonPath('summary.measured', 1);
    }

    public function test_employee_can_view_kpis_but_cannot_manage_them(): void
    {
        $kpi = $this->kpi('Code Quality', $this->engineering, 95, true);
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/kpis')->assertOk();
        $this->withToken($token)->postJson('/api/kpis', [
            'name' => 'Unauthorized KPI',
            'target_value' => 100,
        ])->assertForbidden();
        $this->withToken($token)->putJson('/api/kpis/'.$kpi->id, [
            'name' => 'Unauthorized update',
        ])->assertForbidden();
        $this->withToken($token)->deleteJson('/api/kpis/'.$kpi->id)->assertForbidden();
    }

    public function test_manager_can_create_update_and_delete_kpi(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $create = $this->withToken($token)->postJson('/api/kpis', [
            'name' => 'Release Predictability',
            'description' => 'Tracks planned versus delivered releases.',
            'department_id' => $this->engineering->id,
            'target_value' => 90,
            'unit' => '%',
            'frequency' => 'monthly',
        ]);

        $create->assertCreated()
            ->assertJsonPath('name', 'Release Predictability')
            ->assertJsonPath('is_active', true);

        $kpiId = $create->json('id');
        $this->withToken($token)->putJson('/api/kpis/'.$kpiId, [
            'target_value' => 95,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('target_value', '95.00')
            ->assertJsonPath('is_active', false);

        $this->withToken($token)->deleteJson('/api/kpis/'.$kpiId)
            ->assertOk();
        $this->assertDatabaseMissing('kpis', ['id' => $kpiId]);
    }

    public function test_manager_can_record_measurement_and_view_history(): void
    {
        $kpi = $this->kpi('Code Quality', $this->engineering, 95, true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/kpis/'.$kpi->id.'/measurements', [
            'employee_id' => $this->employee->id,
            'measured_value' => 92.5,
            'measured_at' => '2026-08-19',
            'notes' => 'Monthly quality review',
        ])->assertCreated()
            ->assertJsonPath('measured_value', '92.50');

        $this->withToken($token)->getJson('/api/kpis/'.$kpi->id)
            ->assertOk()
            ->assertJsonPath('measurements.0.employee.user.name', $this->employeeUser->name)
            ->assertJsonPath('measurements.0.notes', 'Monthly quality review');
    }

    private function kpi(string $name, Department $department, float $target, bool $active): Kpi
    {
        return Kpi::create([
            'name' => $name,
            'description' => $name.' description',
            'department_id' => $department->id,
            'target_value' => $target,
            'unit' => '%',
            'frequency' => 'monthly',
            'is_active' => $active,
        ]);
    }
}
