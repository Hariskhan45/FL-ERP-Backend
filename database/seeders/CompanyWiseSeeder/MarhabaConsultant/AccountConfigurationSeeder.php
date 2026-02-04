<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AccountConfigurationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $data = [
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'cost_of_good_sold_raw_material_account_id',
                'account_id' => 101, // updated from 103 to 101
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'un_billed_receivable_account_id',
                'account_id' => 16, // updated from 18 to 16
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'un_earned_income_account_id',
                'account_id' => 96, // updated from 98 to 96
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'receivable_account_id',
                'account_id' => 15, // updated from 17 to 15
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'vat_output_account_id',
                'account_id' => 63, // updated from 65 to 63
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'sale_income_account_id',
                'account_id' => 92, // updated from 94 to 92
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'purchases',
                'name' => 'un_billed_payable_account_id',
                'account_id' => 60, // updated from 62 to 60
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'purchases',
                'name' => 'payable_account_id',
                'account_id' => 59, // updated from 61 to 59
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'purchases',
                'name' => 'vat_input_account_id',
                'account_id' => 23, // updated from 25 to 23
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'inventory',
                'name' => 'raw_material_stock_accounting_id',
                'account_id' => 18, // updated from 20 to 18
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'manufacturing',
                'name' => 'produced_goods_account_id',
                'account_id' => 20, // updated from 22 to 20
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'manufacturing',
                'name' => 'finish_goods_account_id',
                'account_id' => 19, // updated from 21 to 19
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'manufacturing',
                'name' => 'wastage_account_id',
                'account_id' => 107, // updated from 109 to 107
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'general',
                'name' => 'retained_earning_account_id',
                'account_id' => 88, // updated from 90 to 88
                'increase' => 'credit',
                'decrease' => 'debit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'accounting_category' => 'sales',
                'name' => 'cost_of_good_sold_delivered_account_id',
                'account_id' => 108, // remains the same
                'increase' => 'debit',
                'decrease' => 'credit',
                'description' => null,
                'created_by' => $userDetails->id,
                'created_at' => now(),
                'updated_by' => $userDetails->id,
                'updated_at' => now(),
            ],
        ];

        AccountingConfiguration::query()->insert($data);
    }
}
