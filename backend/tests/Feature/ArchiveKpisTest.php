<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Kpi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveKpisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Department $department;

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
    }

    public function test_archive_hides_kpi_from_list_and_show_until_restored(): void
    {
        $kpi = $this->kpi('Code Quality');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/kpis/{$kpi->id}/archive", ['reason' => 'Metric retired'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/kpis')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/kpis/{$kpi->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/kpis?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $kpi->id);
        $this->withToken($token)->getJson('/api/kpis?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/kpis/{$kpi->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/kpis')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/kpis/{$kpi->id}")->assertOk();
    }

    public function test_archived_kpi_cannot_be_updated(): void
    {
        $kpi = $this->kpi('Code Quality');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/kpis/{$kpi->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/kpis/{$kpi->id}", ['name' => 'Renamed KPI'])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $kpi = $this->kpi('Code Quality');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/kpis/{$kpi->id}/archive")->assertForbidden();

        $kpi->archive($this->admin);
        $this->withToken($token)->postJson("/api/kpis/{$kpi->id}/restore")->assertForbidden();
    }

    public function test_archived_kpis_are_excluded_from_the_summary(): void
    {
        $this->kpi('Code Quality');
        $legacy = $this->kpi('Legacy Metric', false);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/kpis')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 1);

        $this->withToken($token)->postJson("/api/kpis/{$legacy->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/kpis')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.inactive', 0);
    }

    private function kpi(string $name, bool $active = true): Kpi
    {
        return Kpi::create([
            'name' => $name,
            'description' => $name.' description',
            'department_id' => $this->department->id,
            'target_value' => 90,
            'unit' => '%',
            'frequency' => 'monthly',
            'is_active' => $active,
        ]);
    }
}
