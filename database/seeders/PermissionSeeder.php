<?php

namespace Database\Seeders;

use App\Models\General\MenuAction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $this->call([
            MenuSeeder\PluginSeeder::class,
            MenuSeeder\MenuSeeder::class,
            MenuSeeder\PermissionSeeder::class
        ]);
    }
}
