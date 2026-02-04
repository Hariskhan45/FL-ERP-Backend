<?php

namespace Database\Seeders\CompanyWiseSeeder\FlaxenPaints;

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
        $userDetails = User::query()->where('email', 'anwar@gmail.com')->first();
        $companyType = CompanyType::query()->where('name', 'Manufacturing')->first();
        $companySubType = CompanySubType::query()->where('name', 'Paint')->where('company_type_id', $companyType->id)->first();
        $branchType = BranchType::query()
            ->where('name', 'Head Office')
            ->first();

        $company = $userDetails->company()->create([
            'name' => 'Flaxen Paints Industry LLC',
            'sub_domain' => 'flaxen',
            'company_type_id' => $companyType->id,
            'company_sub_type_id' => $companySubType->id,
            'description' => 'Flaxen Paints is committed to crafting cutting-edge products while prioritising the well-being of both our team and the environment.',
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);

        $branches = [
            [
                'branch_type_id' => $branchType->id, // 'Head Office
                'name' => 'Head Office',
                'address' => 'Plot # 593 Industrial Area, Umm Al Thuoob Umm Al Quwain, UAE',
                'phone' => '+971 6 766 9442',
                'email' => 'info@flaxenpaints.com',
                'website' => 'https://flaxenpaints.com/',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id,
            ],
            [
                'branch_type_id' => $branchType->id, // 'Head Office
                'name' => 'Lahore Sub Office',
                'address' => 'Liberty Road, Near Kot Abdul Malik, opposite PSO Pump, Lahore',
                'phone' => '+92 345 10 88 888',
                'email' => 'info.pk@flaxenpaints.com',
                'website' => 'https://flaxenpaints.com/',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id,
            ],
            [
                'branch_type_id' => $branchType->id, // 'Head Office
                'name' => 'Swat Sub Office',
                'address' => 'Airport Road near saido shareef Kanju Swat',
                'phone' => '+92 313 99 94 444',
                'email' => 'info.pk@flaxenpaints.com',
                'website' => 'https://flaxenpaints.com/',
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id,
            ]
        ];

        foreach ($branches as $branch) {
            $company->branches()->create($branch);
        }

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
