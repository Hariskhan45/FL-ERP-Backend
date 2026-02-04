<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Workspace\CompanySubscription;
use App\Models\Workspace\Subscription;
use Illuminate\Database\Seeder;

class SubscriptionSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        Subscription::query()->upsert([
            ['name' => 'Free', 'monthly_price' => 0, 'yearly_price' => 0, 'max_users' => 1, 'max_branches' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Basic', 'monthly_price' => 22, 'yearly_price' => 19, 'max_users' => 5, 'max_branches' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Pro', 'monthly_price' => 28, 'yearly_price' => 25, 'max_users' => 20, 'max_branches' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Enterprise', 'monthly_price' => 32, 'yearly_price' => 29, 'max_users' => 0, 'max_branches' => 0, 'created_at' => now(), 'updated_at' => now()],
        ], ['name', 'price']);
    }
}
