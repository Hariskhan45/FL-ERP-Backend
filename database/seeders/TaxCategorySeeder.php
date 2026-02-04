<?php

namespace Database\Seeders;

use App\Models\Finance\TaxCategory;
use Illuminate\Database\Seeder;

class TaxCategorySeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        TaxCategory::query()->insert([
            ['name' => 'Exempted', 'rate' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Zero Rated', 'rate' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'GST', 'rate' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'VAT', 'rate' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cooperate Tax', 'rate' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
