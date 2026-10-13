<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\TrainerProfile;
use App\Models\Training;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Demo trainer account (Phase 4). An internal trainer is also an employee,
 * so the account gets an employee row and a trainer profile, then one
 * existing training and course point at it. Idempotent — everything keys
 * off the email and existing assignments, so re-running is a no-op.
 */
class TrainerDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'trainer.one@example.com'],
            [
                'name' => 'Trainer One',
                'password' => 'password',
                'email_verified_at' => now(),
            ]
        );
        $user->assignRole('Trainer');

        $departmentId = Department::value('id');
        $positionId = JobPosition::value('id');
        $employee = null;
        if ($departmentId && $positionId) {
            $employee = Employee::withArchived()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'department_id' => $departmentId,
                    'job_position_id' => $positionId,
                    'employee_code' => $this->nextEmployeeCode(),
                    'hire_date' => '2024-07-01',
                    'status' => 'active',
                ]
            );
        }

        $profile = TrainerProfile::withArchived()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'employee_id' => $employee?->id,
                'specializations' => ['Technical training', 'Workplace safety'],
                'bio' => 'Internal trainer from the demo seed.',
                'years_experience' => 6,
                'certifications' => ['Certified Technical Trainer (CTT+)'],
                'is_external' => false,
            ]
        );
        if ($employee && $profile->employee_id !== $employee->id) {
            $profile->update(['employee_id' => $employee->id]);
        }

        // Give the trainer demo views data, but never take over a training or
        // course that already has a trainer account assigned.
        if (! Training::where('trainer_id', $user->id)->exists()) {
            Training::whereNull('trainer_id')->first()?->update(['trainer_id' => $user->id]);
        }
        if (! Course::where('trainer_id', $user->id)->exists()) {
            Course::whereNull('trainer_id')->first()?->update(['trainer_id' => $user->id]);
        }
    }

    private function nextEmployeeCode(): string
    {
        $max = (int) Employee::withArchived()->max('id');
        do {
            $code = 'EMP'.str_pad((string) (++$max), 3, '0', STR_PAD_LEFT);
        } while (Employee::withArchived()->where('employee_code', $code)->exists());

        return $code;
    }
}
