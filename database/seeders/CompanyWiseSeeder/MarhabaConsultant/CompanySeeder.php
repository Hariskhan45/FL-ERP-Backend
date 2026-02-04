<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use App\Models\Workspace\CompanySubType;
use App\Models\Workspace\CompanyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class CompanySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $companyType = CompanyType::query()->where('name', 'Services')->first();
        $companySubType = CompanySubType::query()->where('name', 'Maintenance')->where('company_type_id', $companyType->id)->first();
        $branchType = BranchType::query()
            ->where('name', 'Head Office')
            ->first();

        $company = $userDetails->company()->create([
            'name' => 'Marhaba Building Contracting Co. LLC',
            'sub_domain' => 'marhaba',
            'company_type_id' => $companyType->id,
            'company_sub_type_id' => $companySubType->id,
            'description' => 'Marhaba Building Contracting Co. LLC is a leading construction company in the UAE with over 10 years of experience.',
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);

        $branch = $company->branches()->create([
            'branch_type_id' => 1, // 'Head Office
            'name' => 'Head Office',
            'address' => 'P.O.Box: 2165, New Salima Umm Al Quwain, UAE',
            'phone' => '+971 56 575 3063',
            'email' => 'marhaba.contracting@gmail.com',
            'website' => 'https://marhabacontracting.com',
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);

        $userDetails->employee()->create([
            'company_id' => $company->id,
            'branch_id' => $company->branches()->where('name', 'Head Office')->first()->id,
            'employee_code' => generateCode('employee')['employee'],
            'phone' => '+971 50 123 4567',
            'date_of_joining' => '5/27/2024',
        ]);

        $userDetails->update([
            'company_id' => $company->id,
            'branch_id' => $company->branches()->where('name', 'Head Office')->first()->id,
        ]);

        UserLoginRule::query()->create([
            'company_id' => $userDetails->registeredCompany->id,
            'branch_id' => $userDetails->registeredBranch->id,
            'user_id' => $userDetails->id,
            'rule_name' => 'Default Rule',
            'ip_address' => '*',
            'week_days' => 'Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
            'start_time' => null,
            'end_time' => null,
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);
    }
}
