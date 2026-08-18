<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeesSeeder extends Seeder
{
    use WithoutModelEvents;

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
            // Extra employees
            ['user_id' => 11, 'employee_code' => 'EMP011', 'hire_date' => '2023-03-15', 'department_id' => 4, 'job_position_id' => 6],
            ['user_id' => 12, 'employee_code' => 'EMP012', 'hire_date' => '2023-04-20', 'department_id' => 5, 'job_position_id' => 7],
            ['user_id' => 13, 'employee_code' => 'EMP013', 'hire_date' => '2023-05-10', 'department_id' => 6, 'job_position_id' => 8],
            ['user_id' => 14, 'employee_code' => 'EMP014', 'hire_date' => '2023-06-01', 'department_id' => 7, 'job_position_id' => 9],
            ['user_id' => 15, 'employee_code' => 'EMP015', 'hire_date' => '2023-07-15', 'department_id' => 8, 'job_position_id' => 10],
            ['user_id' => 16, 'employee_code' => 'EMP016', 'hire_date' => '2023-08-20', 'department_id' => 9, 'job_position_id' => 11],
            ['user_id' => 17, 'employee_code' => 'EMP017', 'hire_date' => '2023-09-05', 'department_id' => 10, 'job_position_id' => 12],
            ['user_id' => 18, 'employee_code' => 'EMP018', 'hire_date' => '2023-10-10', 'department_id' => 11, 'job_position_id' => 13],
            ['user_id' => 19, 'employee_code' => 'EMP019', 'hire_date' => '2023-11-15', 'department_id' => 12, 'job_position_id' => 14],
            ['user_id' => 20, 'employee_code' => 'EMP020', 'hire_date' => '2024-01-08', 'department_id' => 1, 'job_position_id' => 15],
            ['user_id' => 21, 'employee_code' => 'EMP021', 'hire_date' => '2024-02-14', 'department_id' => 4, 'job_position_id' => 6],
            ['user_id' => 22, 'employee_code' => 'EMP022', 'hire_date' => '2024-03-20', 'department_id' => 5, 'job_position_id' => 7],
            ['user_id' => 23, 'employee_code' => 'EMP023', 'hire_date' => '2024-04-10', 'department_id' => 3, 'job_position_id' => 4],
            ['user_id' => 24, 'employee_code' => 'EMP024', 'hire_date' => '2024-05-15', 'department_id' => 1, 'job_position_id' => 1],
            ['user_id' => 25, 'employee_code' => 'EMP025', 'hire_date' => '2024-06-01', 'department_id' => 8, 'job_position_id' => 10],
        ];

        foreach ($employees as $index => $data) {
            $employees[$index]['status'] = 'active';
            $employees[$index]['created_at'] = now();
            $employees[$index]['updated_at'] = now();
        }

        DB::table('employees')->insert($employees);
    }
}
