<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JobPositionsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('job_positions')->insert([
            [
                'department_id' => 1,
                'title' => 'Software Engineer',
                'code' => 'SE-001',
                'description' => 'Builds and maintains software',
                'level' => 'Mid',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'department_id' => 1,
                'title' => 'Senior Software Engineer',
                'code' => 'SSE-001',
                'description' => 'Senior technical individual contributor',
                'level' => 'Senior',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'department_id' => 2,
                'title' => 'HR Specialist',
                'code' => 'HRS-001',
                'description' => 'Handles HR processes and employee relations',
                'level' => 'Mid',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'department_id' => 3,
                'title' => 'Sales Representative',
                'code' => 'SR-001',
                'description' => 'Drives sales and client relationships',
                'level' => 'Mid',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'department_id' => 1,
                'title' => 'Engineering Manager',
                'code' => 'EM-001',
                'description' => 'Leads the engineering team',
                'level' => 'Senior',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
