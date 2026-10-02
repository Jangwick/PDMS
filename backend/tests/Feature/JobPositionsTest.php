<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Database\Seeders\DepartmentsSeeder;
use Database\Seeders\JobPositionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobPositionsTest extends TestCase
{
    use RefreshDatabase;

    private const LIST = [
        'General Manager', 'Operations Manager', 'Production Supervisor', 'Production Operator', 'Chemical Mixer', 'Quality Control Analyst',
        'Laboratory Technician', 'Safety Officer', 'Maintenance Technician', 'Warehouseman', 'Inventory Controller', 'Purchasing Officer',
        'Sales Representative', 'Accounting Staff', 'HR Staff', 'Administrative Assistant', 'Delivery Driver', 'Utility Worker',
    ];

    public function test_old_positions_are_renamed_in_place_and_the_list_comes_back_in_the_companys_order(): void
    {
        // An installation from before the change: the old titles, one of them held by an employee.
        $operations = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $old = collect(['Software Engineer' => 'SE-001', 'Product Manager' => 'PM-001', 'Sales Representative' => 'SR-001', 'A position added by hand' => 'X-1'])
            ->map(fn (string $code, string $title) => JobPosition::create(['department_id' => $operations->id, 'title' => $title, 'code' => $code]));
        $employee = Employee::create([
            'user_id' => User::factory()->create()->id,
            'department_id' => $operations->id,
            'job_position_id' => $old['Software Engineer']->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);

        (require database_path('migrations/2026_10_03_000004_replace_job_positions_with_plant_roles.php'))->up();

        // Renamed, not replaced: the employee still holds the same position row.
        $this->assertSame('Production Operator', $employee->fresh()->jobPosition->title);
        $this->assertSame('General Manager', $old['Product Manager']->fresh()->title);
        $this->assertSame('A position added by hand', $old['A position added by hand']->fresh()->title);
        $this->assertSame(1, JobPosition::where('title', 'Sales Representative')->count());
        $this->assertSame($operations->id, JobPosition::where('title', 'Warehouseman')->value('department_id'));

        // Running it again changes nothing.
        (require database_path('migrations/2026_10_03_000004_replace_job_positions_with_plant_roles.php'))->up();
        $this->assertSame(19, JobPosition::count());

        // The 18 come back in the company's order; one that is not on the list sorts first (0).
        $titles = $this->actingAs(User::factory()->create())->getJson('/api/job-positions?per_page=100')->assertOk()->json('data.*.title');
        $this->assertSame(['A position added by hand', ...self::LIST], $titles);
    }

    public function test_a_new_database_is_seeded_with_the_same_list_and_order(): void
    {
        $this->seed([DepartmentsSeeder::class, JobPositionsSeeder::class]);

        $titles = $this->actingAs(User::factory()->create())->getJson('/api/job-positions?per_page=100')->assertOk()->json('data.*.title');
        $this->assertSame(self::LIST, $titles);
    }
}
