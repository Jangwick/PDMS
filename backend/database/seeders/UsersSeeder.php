<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UsersSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = [
            ['name' => 'System Admin', 'email' => 'system.admin@example.com', 'role' => 'System Admin'],
            ['name' => 'HR Admin', 'email' => 'hr.admin@example.com', 'role' => 'HR Admin'],
            ['name' => 'Manager One', 'email' => 'manager.one@example.com', 'role' => 'Manager'],
            ['name' => 'Manager Two', 'email' => 'manager.two@example.com', 'role' => 'Manager'],
            ['name' => 'Employee One', 'email' => 'employee.one@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Two', 'email' => 'employee.two@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Three', 'email' => 'employee.three@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Four', 'email' => 'employee.four@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Five', 'email' => 'employee.five@example.com', 'role' => 'Employee'],
            ['name' => 'Employee Six', 'email' => 'employee.six@example.com', 'role' => 'Employee'],
        ];

        foreach ($users as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => 'password', // hashed by the User model's hashed cast
                    'email_verified_at' => now(),
                ]
            );
            $user->assignRole($data['role']);
        }
    }
}
