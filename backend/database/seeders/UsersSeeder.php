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
            ['name' => 'System Admin', 'email' => 'system.admin@example.com', 'role' => 'Admin'],
            ['name' => 'HR Admin', 'email' => 'hr.admin@example.com', 'role' => 'Admin'],
            ['name' => 'Manager One', 'email' => 'manager.one@example.com', 'role' => 'Admin'],
            ['name' => 'Manager Two', 'email' => 'manager.two@example.com', 'role' => 'Admin'],
            ['name' => 'Employee One', 'email' => 'employee.one@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Two', 'email' => 'employee.two@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Three', 'email' => 'employee.three@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Four', 'email' => 'employee.four@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Five', 'email' => 'employee.five@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Six', 'email' => 'employee.six@example.com', 'role' => 'Employee'],
            // Extra users for expanded data
            ['name' => 'Employee Seven', 'email' => 'employee.seven@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Eight', 'email' => 'employee.eight@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Nine', 'email' => 'employee.nine@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Ten', 'email' => 'employee.ten@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Eleven', 'email' => 'employee.eleven@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Twelve', 'email' => 'employee.twelve@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Thirteen', 'email' => 'employee.thirteen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Fourteen', 'email' => 'employee.fourteen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Fifteen', 'email' => 'employee.fifteen@example.com', 'role' => 'Employee'],
            ['name' => 'Manager Three', 'email' => 'manager.three@example.com', 'role' => 'Admin'],
            ['name' => 'Manager Four', 'email' => 'manager.four@example.com', 'role' => 'Admin'],
            ['name' => 'Employee Sixteen', 'email' => 'employee.sixteen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Seventeen', 'email' => 'employee.seventeen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Eighteen', 'email' => 'employee.eighteen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Nineteen', 'email' => 'employee.nineteen@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Twenty', 'email' => 'employee.twenty@example.com', 'role' => 'Employee'],
            // Trainer account (Phase 4); its employee row, profile and
            // assignments are added by TrainerDemoSeeder.
            ['name' => 'Trainer One', 'email' => 'trainer.one@example.com', 'role' => 'Trainer'],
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
