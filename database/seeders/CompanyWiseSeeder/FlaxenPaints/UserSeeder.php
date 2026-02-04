<?php

namespace Database\Seeders\CompanyWiseSeeder\FlaxenPaints;

use App\Models\Finance\AccountingConfiguration;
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
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetail = User::query()->create([
            'name' => 'Anwar Shah',
            'email' => 'anwar@gmail.com',
            'password' => Hash::make('12345678'),
        ]);
    }
}
