<?php

namespace Database\Seeders;

use App\Models\Workspace\CompanySubType;
use App\Models\Workspace\CompanyType;
use Illuminate\Database\Seeder;

class CompanyTypeSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        CompanyType::query()->upsert([
            ['name' => 'Manufacturing', 'description' => 'to manufacture something', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Services', 'description' => 'provide services to others', 'created_by' => 1,  'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Trading', 'description' => 'deal in goods', 'created_by' => 1,  'created_at' => now(), 'updated_at' => now()],
        ], ['name']);

        CompanySubType::query()->upsert([
            ['name' => 'Paint', 'description' => 'manufacturing of paints', 'company_type_id' => 1, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Automobile', 'description' => 'manufacturing of vehicles', 'company_type_id' => 1, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Electronics', 'description' => 'manufacturing of electronics', 'company_type_id' => 1, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Software', 'description' => 'providing software services', 'company_type_id' => 2, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Hardware', 'description' => 'providing hardware services', 'company_type_id' => 2, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Maintenance', 'description' => 'providing maintenance services', 'company_type_id' => 2, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Grocery', 'description' => 'trading of grocery items', 'company_type_id' => 3, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Stationary', 'description' => 'trading of stationary items', 'company_type_id' => 3, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Clothing', 'description' => 'trading of clothing items', 'company_type_id' => 3, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Footwear', 'description' => 'trading of footwear items', 'company_type_id' => 3, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Paint', 'description' => 'trading of paints', 'company_type_id' => 3, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()],
        ], ['name']);
    }
}
