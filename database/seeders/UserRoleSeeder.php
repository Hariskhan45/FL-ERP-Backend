<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserRoleSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $superAdminRole = Role::where('name', 'Super Admin')->first();
        $adminRole = Role::where('name', 'Admin')->first();
        $ceoRole = Role::where('name', 'Chief Executive Officer')->first();
        $directorRole = Role::where('name', 'Director')->first();
        $chairmanRole = Role::where('name', 'Chairman')->first();

        $suhaib = User::where('email', 'suhaibzia786@gmail.com')->first();
        $anwar = User::where('email', 'anwar@gmail.com')->first();

        $permissions = Permission::all();
        foreach ($permissions as $permission) {
            $superAdminRole->givePermissionTo($permission);
            $adminRole->givePermissionTo($permission);
            $ceoRole->givePermissionTo($permission);
            $directorRole->givePermissionTo($permission);
            $chairmanRole->givePermissionTo($permission);
        }

        $suhaib->assignRole([$superAdminRole]);
        $anwar->assignRole([$adminRole, $ceoRole, $directorRole, $chairmanRole]);
    }
}
