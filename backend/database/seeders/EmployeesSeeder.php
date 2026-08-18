<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeesSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $employees = [
            ['user_id' => 1, 'employee_code' => 'EMP001', 'hire_date' => '2020-01-15', 'department_id' => 1, 'job_position_id' => 5],
            ['user_id' => 2, 'employee_code' => 'EMP002', 'hire_date' => '2019-03-10', 'department_id' => 2, 'job_position_id' => 3],
            ['user_id' => 3, 'employee_code' => 'EMP003', 'hire_date' => '2018-06-20', 'department_id' => 1, 'job_position_id' => 5],
            ['user_id' => 4, 'employee_code' => 'EMP004', 'hire_date' => '2021-02-01', 'department_id' => 1, 'job_position_id' => 2],
            ['user_id' => 5, 'employee_code' => 'EMP005', 'hire_date' => '2022-07-18', 'department_id' => 1, 'job_position_id' => 1],
            ['user_id' => 6, 'employee_code' => 'EMP006', 'hire_date' => '2022-08-05', 'department_id' => 1, 'job_position_id' => 1],
            ['user_id' => 7, 'employee_code' => 'EMP007', 'hire_date' => '2022-09-12', 'department_id' => 1, 'job_position_id' => 1],
            ['user_id' => 8, 'employee_code' => 'EMP008', 'hire_date' => '2021-11-23', 'department_id' => 3, 'job_position_id' => 4],
            ['user_id' => 9, 'employee_code' => 'EMP009', 'hire_date' => '2021-12-01', 'department_id' => 3, 'job_position_id' => 4],
            ['user_id' => 10, 'employee_code' => 'EMP010', 'hire_date' => '2023-01-30', 'department_id' => 1, 'job_position_id' => 2],
        ];

        foreach ($employees as $index => $data) {
            $employees[$index]['status'] = 'active';
            $employees[$index]['created_at'] = now();
            $employees[$index]['updated_at'] = now();
        }

        DB::table('employees')->insert($employees);
    }
}
