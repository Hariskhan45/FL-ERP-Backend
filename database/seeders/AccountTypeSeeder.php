<?php

namespace Database\Seeders;

use App\Models\Finance\Account;
use App\Models\Finance\AccountType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccountTypeSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $accounts = [
            [
                'name' => 'Asset',
                'code' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Liability',
                'code' => 200,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Equity',
                'code' => 300,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Operating Income',
                'code' => 400,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Cost of Goods Sold',
                'code' => 500,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Operating Expenses',
                'code' => 600,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Non-Operating Income',
                'code' => 700,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Non-Operating Expenses',
                'code' => 800,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        ];
        $userDetails = User::query()->where('email', 'suhaibzia786@gmail.com')->first();
        foreach ($accounts as $accountTypeData) {
            AccountType::query()->updateOrCreate([
                'name' => $accountTypeData['name'],
                'code' => $accountTypeData['code'],
                'created_at' => $accountTypeData['created_at'],
                'updated_at' => $accountTypeData['updated_at'],
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id
            ]);
        }
    }
}
