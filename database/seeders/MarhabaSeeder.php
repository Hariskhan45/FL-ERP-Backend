<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class MarhabaSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CompanyWiseSeeder\MarhabaConsultant\PermissionSeeder::class,
//            CompanyWiseSeeder\MarhabaConsultant\CompanyPluginSeeder::class,
//            CompanyWiseSeeder\MarhabaConsultant\MarhabaSeeder::class,
        ]);
    }
}
