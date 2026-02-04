<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class FlaxenSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CompanyWiseSeeder\FlaxenPaints\PermissionSeeder::class,
//            CompanyWiseSeeder\FlaxenPaints\CompanyPluginSeeder::class,
//            CompanyWiseSeeder\FlaxenPaints\FlaxenSeeder::class,
        ]);
    }
}
