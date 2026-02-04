<?php

namespace Database\Seeders;

use App\Models\HRM\Department;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetail = User::query()->create([
            'name' => 'Syed Suhaib Zia',
            'email' => 'suhaibzia786@gmail.com',
            'password' => Hash::make('12345678'),
        ]);

        $superAdminRole = Role::query()->updateOrCreate([
            'name' => 'Super Admin',
        ]);

        $userDetail->assignRole([$superAdminRole]);
    }
}
