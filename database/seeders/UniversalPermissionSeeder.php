<?php

namespace Database\Seeders;

use App\Models\General\MenuAction;
use App\Models\User;
use App\Models\UserFavouritePlugin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UniversalPermissionSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Backup current permissions
        $rolePermissionsBackup = [];
        $userPermissionsBackup = [];
        $userFavouritePluginsBackup = [];

        $roles = Role::all();
        foreach ($roles as $role) {
            $rolePermissionsBackup[$role->id] = $role->permissions->pluck('name')->toArray();
        }

        $users = User::all();
        foreach ($users as $user) {
            $userPermissionsBackup[$user->id] = $user->permissions->pluck('name')->toArray();
            $userFavouritePluginsBackup[$user->id] = UserFavouritePlugin::where('user_id', $user->id)->get();
        }

        // Truncate tables
        DB::table('role_has_permissions')->truncate();
        DB::table('model_has_permissions')->truncate();
        Permission::query()->truncate();
        UserFavouritePlugin::query()->truncate();

        // Fetch all actions
        $actions = MenuAction::all();

        // Fetch roles
//        $superAdminRole = Role::where('name', 'Super Admin')->first();
//        $adminRole = Role::where('name', 'Admin')->first();
//        $ceoRole = Role::where('name', 'Chief Executive Officer')->first();
//        $directorRole = Role::where('name', 'Director')->first();
//        $chairmanRole = Role::where('name', 'Chairman')->first();

        foreach ($actions as $action) {
            $permissionName = Str::slug($action->pluginCategory->name) . '.' . Str::slug($action->plugin->name) . '.' . Str::slug($action->menu->name) . '.' . Str::slug($action->name);

            // Create the permission
            $permission = Permission::query()->upsert([
                'name' => $permissionName,
                'plugin_category_id' => $action->plugin_category_id,
                'plugin_id' => $action->plugin_id,
                'menu_id' => $action->menu_id,
                'menu_action_id' => $action->id,
                'guard_name' => 'web'
            ], ['name', 'plugin_category_id', 'plugin_id', 'menu_id', 'menu_action_id', 'guard_name']);

        }

        // Restore old permissions to roles
        foreach ($rolePermissionsBackup as $roleId => $permissions) {
            $role = Role::findById($roleId);
            if ($role) {
                $role->syncPermissions($permissions);
            }
        }

        // Restore old permissions to users
        foreach ($userPermissionsBackup as $userId => $permissions) {
            $user = User::find($userId);
            if ($user) {
                $user->syncPermissions($permissions);
            }
        }

        // Recreate UserFavouritePlugin entries
        foreach ($userFavouritePluginsBackup as $userId => $favouritePlugins) {
            foreach ($favouritePlugins as $favouritePlugin) {
                UserFavouritePlugin::create([
                    'company_id' => $favouritePlugin->company_id,
                    'branch_id' => $favouritePlugin->branch_id,
                    'user_id' => $userId,
                    'plugin_id' => $favouritePlugin->plugin_id,
                    'created_by' => $favouritePlugin->created_by,
                    'updated_by' => $favouritePlugin->updated_by,
                    'created_at' => $favouritePlugin->created_at,
                    'updated_at' => $favouritePlugin->updated_at,
                ]);
            }
        }

        // Fetch user
        $user = User::where('email', 'suhaibzia786@gmail.com')->first();

        // Assign roles to user
        if ($user) {
            $superAdminRole = Role::where('name', 'Super Admin')->first();
            $adminRole = Role::where('name', 'Admin')->first();
            if ($superAdminRole && $adminRole) {
                $user->assignRole([$superAdminRole, $adminRole]);
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }
}
