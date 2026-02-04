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

class DepartmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $department = Department::query()->create([
            'name' => 'Board of Governors',
            'company_id' => $userDetails->company_id,
            'branch_id' => $userDetails->branch_id,
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);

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
            'department_id' => $department->id,
            'designation_id' => $department->designations->where('name', 'Chief Executive Officer')->first()->id,
        ]);

//        $userDetails->employee->update([
//            'department_id' => $department->id,
//        ]);
    }
}
