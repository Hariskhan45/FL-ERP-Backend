<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\Currency;
use App\Models\User;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        Currency::query()->insert([
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'United States Dollar',
                'code' => 'USD',
                'symbol' => '$',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Euro',
                'code' => 'EUR',
                'symbol' => '€',
                'thousand_separator' => '.',
                'decimal_separator' => ',',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Pound Sterling',
                'code' => 'GBP',
                'symbol' => '£',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Australian Dollar',
                'code' => 'AUD',
                'symbol' => '$',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Canadian Dollar',
                'code' => 'CAD',
                'symbol' => '$',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Swiss Franc',
                'code' => 'CHF',
                'symbol' => 'CHF',
                'thousand_separator' => "'",
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Chinese Yuan',
                'code' => 'CNY',
                'symbol' => '¥',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Japanese Yen',
                'code' => 'JPY',
                'symbol' => '¥',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 0,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'United Arab Emirates Dirham',
                'code' => 'AED',
                'symbol' => 'د.إ',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Saudi Riyal',
                'code' => 'SAR',
                'symbol' => 'ر.س',
                'thousand_separator' => ',',
                'decimal_separator' => '.',
                'decimal_digits' => 2,
                'is_active' => true,
            ]
        ]);
    }
}
