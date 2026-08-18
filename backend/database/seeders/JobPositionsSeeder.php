<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JobPositionsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $positions = [
            ['department_id' => 1, 'title' => 'Software Engineer', 'code' => 'SE-001', 'description' => 'Builds and maintains software', 'level' => 'Mid'],
            ['department_id' => 1, 'title' => 'Senior Software Engineer', 'code' => 'SSE-001', 'description' => 'Senior technical individual contributor', 'level' => 'Senior'],
            ['department_id' => 2, 'title' => 'HR Specialist', 'code' => 'HRS-001', 'description' => 'Handles HR processes and employee relations', 'level' => 'Mid'],
            ['department_id' => 3, 'title' => 'Sales Representative', 'code' => 'SR-001', 'description' => 'Drives sales and client relationships', 'level' => 'Mid'],
            ['department_id' => 1, 'title' => 'Engineering Manager', 'code' => 'EM-001', 'description' => 'Leads the engineering team', 'level' => 'Senior'],
            ['department_id' => 4, 'title' => 'Marketing Specialist', 'code' => 'MS-001', 'description' => 'Creates and executes marketing campaigns', 'level' => 'Mid'],
            ['department_id' => 5, 'title' => 'Financial Analyst', 'code' => 'FA-001', 'description' => 'Analyzes financial data and prepares reports', 'level' => 'Mid'],
            ['department_id' => 6, 'title' => 'Operations Coordinator', 'code' => 'OC-001', 'description' => 'Coordinates daily operational activities', 'level' => 'Junior'],
            ['department_id' => 7, 'title' => 'IT Support Specialist', 'code' => 'ITSS-001', 'description' => 'Provides technical support to staff', 'level' => 'Junior'],
            ['department_id' => 8, 'title' => 'Customer Success Manager', 'code' => 'CSM-001', 'description' => 'Manages customer relationships and retention', 'level' => 'Senior'],
            ['department_id' => 9, 'title' => 'Product Manager', 'code' => 'PM-001', 'description' => 'Drives product vision and roadmap', 'level' => 'Senior'],
            ['department_id' => 10, 'title' => 'Legal Counsel', 'code' => 'LC-001', 'description' => 'Provides legal advice and contract review', 'level' => 'Senior'],
            ['department_id' => 11, 'title' => 'UX Designer', 'code' => 'UX-001', 'description' => 'Designs user interfaces and experiences', 'level' => 'Mid'],
            ['department_id' => 12, 'title' => 'QA Engineer', 'code' => 'QA-001', 'description' => 'Tests software and ensures quality standards', 'level' => 'Mid'],
            ['department_id' => 1, 'title' => 'DevOps Engineer', 'code' => 'DE-001', 'description' => 'Manages CI/CD and infrastructure', 'level' => 'Senior'],
        ];

        foreach ($positions as &$pos) {
            $pos['is_active'] = true;
            $pos['created_at'] = now();
            $pos['updated_at'] = now();
        }

        DB::table('job_positions')->insert($positions);
    }
}
