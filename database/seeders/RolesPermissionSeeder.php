<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class RolesPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
         // Create Permissions
        $adminPermissions = [
            //Dashboard
            'dashboard.view',

            //Users
            'users.management',
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',

            //Roles
            'roles.view',
            'roles.create',
            'roles.edit',
            'roles.delete',

            //Activity Logs
            'activity-logs.view',
            'activity-logs.create',
            'activity-logs.edit',
            'activity-logs.delete',

        ];

        foreach ($adminPermissions as $permission) {
            Permission::updateOrCreate(['name' => $permission], ['name' => $permission]);
        }

        // Create Roles and Assign Permissions
        $admin = Role::updateOrCreate(['name' => 'admin']);
        $admin->givePermissionTo($adminPermissions);

        $adminUser = User::where('email', 'admin@mail.com')->first();
        if ($adminUser) {
            $adminUser->assignRole($admin);
        }

    }
}
