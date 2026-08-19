<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class EnrollmentsSeeder extends Seeder
{
    public function run(): void
    {
        $courses = Course::where('is_published', true)->pluck('id')->values();
        if ($courses->isEmpty()) {
            return;
        }

        $employees = Employee::where('status', 'active')->pluck('id')->values();
        if ($employees->isEmpty()) {
            return;
        }

        $statuses = ['enrolled', 'in_progress', 'completed', 'completed', 'enrolled'];
        $index = 0;

        foreach ($employees as $employeeId) {
            $courseId = $courses[$index % $courses->count()];
            $status = $statuses[$index % count($statuses)];

            Enrollment::firstOrCreate(
                [
                    'employee_id' => $employeeId,
                    'course_id' => $courseId,
                ],
                [
                    'status' => $status,
                    'enrolled_at' => now()->subDays(10 + $index),
                    'completed_at' => $status === 'completed' ? now()->subDays($index) : null,
                ]
            );

            $index++;
        }
    }
}
