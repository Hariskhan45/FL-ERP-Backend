<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class MarhabaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
        ]);
        Auth::attempt(['email' => 'asif@gmail.com', 'password' => '12345678']);
        $this->call([
            CompanySeeder::class,
            AccountSeeder::class,
            AccountConfigurationSeeder::class,
            CompanyPluginSeeder::class,
            DepartmentSeeder::class,
//            DesignationSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            CustomerTypeSeeder::class,
            PaymentMethodSeeder::class,
//            ProductCategorySeeder::class,
            SubscriptionSeeder::class,
            UnitSeeder::class,
//            CurrencySeeder::class,
            WorkingShiftSeeder::class
        ]);

        Auth::logout();
    }
}
