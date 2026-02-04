<?php

namespace Database\Seeders;

use App\Models\General\MenuAction;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionBackupSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Truncate permissions table
        Permission::query()->truncate();

        // Fetch all actions
        $actions = MenuAction::all();

        foreach ($actions as $action) {
            $permissionName = Str::slug($action->pluginCategory->name) . '.' . Str::slug($action->plugin->name) . '.' . Str::slug($action->menu->name) . '.' . Str::slug($action->name);

            // Upsert the permission
            Permission::query()->upsert(
                [
                    'name' => $permissionName,
                    'plugin_category_id' => $action->plugin_category_id,
                    'plugin_id' => $action->plugin_id,
                    'menu_id' => $action->menu_id,
                    'menu_action_id' => $action->id,
                    'guard_name' => 'web'
                ],
                ['name', 'plugin_category_id', 'plugin_id', 'menu_id', 'menu_action_id', 'guard_name']
            );
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }
}
