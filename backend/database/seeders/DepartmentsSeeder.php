<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DepartmentsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $departments = [
            ['name' => 'Engineering', 'code' => 'ENG', 'description' => 'Engineering department'],
            ['name' => 'HR', 'code' => 'HR', 'description' => 'Human Resources department'],
            ['name' => 'Sales', 'code' => 'SAL', 'description' => 'Sales department'],
            ['name' => 'Marketing', 'code' => 'MKT', 'description' => 'Marketing and brand management'],
            ['name' => 'Finance', 'code' => 'FIN', 'description' => 'Financial operations and accounting'],
            ['name' => 'Operations', 'code' => 'OPS', 'description' => 'Day-to-day business operations'],
            ['name' => 'IT Support', 'code' => 'ITS', 'description' => 'IT infrastructure and support'],
            ['name' => 'Customer Success', 'code' => 'CSU', 'description' => 'Customer onboarding and success'],
            ['name' => 'Product', 'code' => 'PRD', 'description' => 'Product management and strategy'],
            ['name' => 'Legal', 'code' => 'LGL', 'description' => 'Legal and compliance'],
            ['name' => 'Design', 'code' => 'DSN', 'description' => 'UI/UX and graphic design'],
            ['name' => 'Quality Assurance', 'code' => 'QA', 'description' => 'Testing and quality control'],
        ];

        foreach ($departments as &$dept) {
            $dept['manager_id'] = null;
            $dept['is_active'] = true;
            $dept['created_at'] = now();
            $dept['updated_at'] = now();
        }

        DB::table('departments')->insert($departments);
    }
}
