<?php

namespace Tests\Feature;

use App\Models\Kpi;
use App\Models\KpiMeasurement;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\KpiDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KpiDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_gives_every_kpi_a_value_and_running_it_again_adds_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $automatic = Kpi::where('source', '!=', 'manual')->get();
        $this->assertEqualsCanonicalizing(array_keys(Kpi::SOURCES), [...$automatic->pluck('source'), 'goals.completed']);
        foreach ($automatic as $kpi) {
            $this->assertGreaterThan(3, $kpi->measurements()->distinct()->count('employee_id'), $kpi->name.' has values for only a few employees');
            $this->assertGreaterThan(1, $kpi->measurements()->distinct()->count('measured_at'), $kpi->name.' has no history');
        }

        $revenue = Kpi::where('name', 'Monthly Revenue')->first();
        $this->assertSame('486500.00', $revenue->latestMeasurement->measured_value);
        $this->assertSame(0, Kpi::where('source', 'manual')->doesntHave('measurements')->count());

        $tables = ['kpis', 'kpi_measurements', 'goal_updates', 'progress', 'attendance', 'employee_competencies'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        $this->seed(KpiDemoSeeder::class);

        $this->assertEquals($before, collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]));
        $this->assertSame(0, KpiMeasurement::where('measured_value', '<', 0)->count());
    }
}
