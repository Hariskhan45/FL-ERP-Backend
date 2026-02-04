<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Database\Seeders\MenuSeeder\MenuSeeder;
use Database\Seeders\MenuSeeder\PluginSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
        ]);

//        Event::fake();

        Auth::attempt(['email' => 'anwar@gmail.com', 'password' => '12345678']);

        $this->call([
            AccountTypeSeeder::class,
            PermissionSeeder::class,
            CompanyTypeSeeder::class,
            BranchTypeSeeder::class,
            ColorCodeSeeder::class,
            PurchaseRequisitionStatusSeeder::class,
            MenuSeeder::class,
            TaxCategorySeeder::class,
            PluginSeeder::class,
            SettingSeeder::class,
            SubscriptionSeeder::class,
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
        ]);

//        Event::flush();

//        Auth::logout();

//        $this->call([
//            CompanyWiseSeeder\FlaxenPaints\FlaxenSeeder::class,
//            CompanyWiseSeeder\MarhabaConsultant\MarhabaSeeder::class,
//        ]);
    }
}
