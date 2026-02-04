<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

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

class DesignationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $department = Department::query()
            ->where([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Board of Governors'
            ])
            ->first();

        $designations = [
            [
                'name' => 'Chief Executive Officer',
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Chairman',
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Director',
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'General Manager',
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        ];

//        $department->designations->createMany($designations);
        foreach ($designations as $designation) {
            Designation::query()->create([
                ...$designation,
                'department_id' => $department->id,
            ]);
        }

        $userDetails->employee->update([
            'designation_id' => $department->designations->where('name', 'Chief Executive Officer')->first()->id,
        ]);
    }
}
