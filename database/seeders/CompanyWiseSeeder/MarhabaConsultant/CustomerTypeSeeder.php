<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Sale\CustomerType;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerTypeSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $customerTypes = [
            ['name' => 'Distributor'],
            ['name' => 'Reseller'],
            ['name' => 'Customer'],
            ['name' => 'General Customer'],
        ];

        foreach ($customerTypes as $customerType) {
            CustomerType::query()->create([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                ...$customerType,
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ]);
        }
    }
}
