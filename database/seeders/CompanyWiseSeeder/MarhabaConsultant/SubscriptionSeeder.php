<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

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
        $user = User::query()->where('email', 'asif@gmail.com')->first();
        if ($user) {
            $companySubscription = new CompanySubscription();
            $companySubscription->company_id = $user->registeredCompany->id;
            $companySubscription->subscription_id = Subscription::query()->where('name', 'Enterprise')->first()->id;
            $companySubscription->interval = 'yearly';
            $companySubscription->start_date = now();
            $companySubscription->end_date = now()->addYear();
            $companySubscription->is_active = true;
            $companySubscription->is_trial = false;
            $companySubscription->trial_days = 0;
            $companySubscription->save();
        }
    }
}
