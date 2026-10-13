<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesAndPermissionsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $modules = [
            'dashboard' => ['view'],
            'employees' => ['view', 'create', 'edit', 'delete'],
            'departments' => ['view', 'create', 'edit', 'delete'],
            'positions' => ['view', 'create', 'edit', 'delete'],
            'competencies' => ['view', 'create', 'edit', 'delete'],
            'goals' => ['view', 'create', 'edit', 'delete'],
            'kpis' => ['view', 'create', 'edit', 'delete'],
            'reviews' => ['view', 'create', 'edit', 'delete'],
            'feedback' => ['view', 'create', 'edit', 'delete'],
            'training' => ['view', 'create', 'edit', 'delete'],
            'courses' => ['view', 'create', 'edit', 'delete'],
            'recognitions' => ['view', 'create', 'edit', 'delete'],
            'succession' => ['view', 'create', 'edit', 'delete'],
            'reports' => ['view', 'create', 'edit', 'delete'],
            'settings' => ['view', 'create', 'edit', 'delete'],
        ];

        $permissionNames = [];
        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $permissionNames[] = $action . ' ' . $module;
            }
        }

        // Audit log viewing is restricted to Admin
        $auditLogPermission = 'view audit logs';
        $allPermissionNames = array_merge($permissionNames, [$auditLogPermission]);

        foreach ($allPermissionNames as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $employeePermissions = [
            'view dashboard',
            'view employees',
            'view departments',
            'view positions',
            'view competencies',
            'view goals',
            'view kpis',
            'view reviews',
            'view feedback',
            'view training',
            'view courses',
            'view recognitions',
            'view succession',
            'view reports',
            'create goals',
            'create feedback',
        ];

        // Trainer (Phase 4): own-view dashboard/reports, read names for
        // attendance and grading, and write access only to the trainings and
        // courses they are assigned to — the controllers scope edits to
        // `trainer_id === user.id` for this role.
        $trainerPermissions = [
            'view dashboard',
            'view employees',
            'view competencies',
            'view training',
            'edit training',
            'view courses',
            'edit courses',
            'view reports',
        ];

        $roles = [
            'Employee' => $employeePermissions,
            'Trainer' => $trainerPermissions,
            'Admin' => $allPermissionNames,
        ];

        foreach ($roles as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }

        // Retire the old three-tier roles: move their users to Admin, then
        // drop the roles. Idempotent — re-running is a no-op once migrated.
        foreach (['System Admin', 'HR Admin', 'Manager'] as $oldRole) {
            $role = Role::where('name', $oldRole)->where('guard_name', 'web')->first();
            if ($role) {
                $role->users()->get()->each(fn ($user) => $user->assignRole('Admin'));
                $role->delete();
            }
        }
    }
}
