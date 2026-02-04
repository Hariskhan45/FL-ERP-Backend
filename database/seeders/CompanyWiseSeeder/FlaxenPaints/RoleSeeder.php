<?php

namespace Database\Seeders\CompanyWiseSeeder\FlaxenPaints;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\HRM\Designation;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'anwar@gmail.com')->first();
        $userDetails = User::query()->where('email', 'Delawarshah8@gmail.com')->first();
        $userDetails = User::query()->where('email', 'hazrat@flaxenpaints.com')->first();
        $userDetails = User::query()->where('email', 'sales1@flaxenpaints.com')->first();
        $designations = Designation::query()
            ->where([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
            ])
            ->get();

        foreach ($designations as $designation) {
            $role = Role::query()->updateOrCreate([
                'name' => $designation->name,
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
            ]);
            $userDetails->assignRole($role->name);
        }
    }
}
