<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\Inventory\Unit;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use App\Models\Workspace\CompanySubType;
use App\Models\Workspace\CompanyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        Unit::query()->upsert([
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'BAG',
                'short_name' => 'BAG',
                'description' => 'Items in bags',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Quarter',
                'short_name' => 'QTR',
                'description' => 'Items in quarter',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'KG',
                'short_name' => 'KG',
                'description' => 'Items in kgs',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'GRM',
                'short_name' => 'GRM',
                'description' => 'items in grams',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'DRUM',
                'short_name' => 'DRUM',
                'description' => 'items in drums',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'LTR',
                'short_name' => 'LTR',
                'description' => 'items in litres',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'GLN',
                'short_name' => 'GLN',
                'description' => 'items in gallons',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'QTY',
                'short_name' => 'QTY',
                'description' => 'items in quantity',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'NUMBER',
                'short_name' => 'NUMBER',
                'description' => 'items in numbers',
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'BOTTLE',
                'short_name' => 'BOTTLE',
                'description' => 'items in bottles',
                'created_at' => now(),
                'updated_at' => now()
            ],
        ], ['company_id,', 'branch_id', 'name']);
    }
}
