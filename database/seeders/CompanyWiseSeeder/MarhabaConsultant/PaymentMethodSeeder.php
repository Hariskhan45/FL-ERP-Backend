<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        $methods = [
            ['name' => 'Cash'],
            ['name' => 'Bank'],
        ];

        foreach ($methods as $method) {
            PaymentMethod::query()->create([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                ...$method,
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ]);
        }
    }
}
