<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UsersSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $users = [
            ['name' => 'System Admin', 'email' => 'system.admin@pdms.ph', 'role' => 'Admin'],
            ['name' => 'HR Admin', 'email' => 'hr.admin@pdms.ph', 'role' => 'Admin'],
            ['name' => 'Manager One', 'email' => 'manager.one@pdms.ph', 'role' => 'Admin'],
            ['name' => 'Manager Two', 'email' => 'manager.two@pdms.ph', 'role' => 'Admin'],
            ['name' => 'Employee One', 'email' => 'employee.one@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Two', 'email' => 'employee.two@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Three', 'email' => 'employee.three@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Four', 'email' => 'employee.four@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Five', 'email' => 'employee.five@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Six', 'email' => 'employee.six@pdms.ph', 'role' => 'Employee'],
            // Extra users for expanded data
            ['name' => 'Employee Seven', 'email' => 'employee.seven@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Eight', 'email' => 'employee.eight@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Nine', 'email' => 'employee.nine@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Ten', 'email' => 'employee.ten@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Eleven', 'email' => 'employee.eleven@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Twelve', 'email' => 'employee.twelve@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Thirteen', 'email' => 'employee.thirteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Fourteen', 'email' => 'employee.fourteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Fifteen', 'email' => 'employee.fifteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Manager Three', 'email' => 'manager.three@pdms.ph', 'role' => 'Admin'],
            ['name' => 'Manager Four', 'email' => 'manager.four@pdms.ph', 'role' => 'Admin'],
            ['name' => 'Employee Sixteen', 'email' => 'employee.sixteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Seventeen', 'email' => 'employee.seventeen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Eighteen', 'email' => 'employee.eighteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Nineteen', 'email' => 'employee.nineteen@pdms.ph', 'role' => 'Employee'],
            ['name' => 'Employee Twenty', 'email' => 'employee.twenty@pdms.ph', 'role' => 'Employee'],
            // Trainer account (Phase 4); its employee row, profile and
            // assignments are added by TrainerDemoSeeder.
            ['name' => 'Trainer One', 'email' => 'trainer.one@pdms.ph', 'role' => 'Trainer'],
        ];

        foreach ($users as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => 'password',
                    'email_verified_at' => now(),
                ]
            );
            $user->assignRole($data['role']);
        }
    }
}
