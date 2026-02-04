<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\User;
use App\Models\Workspace\CompanyPlugin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Fetch all roles assigned to the user
        $role = Role::query()
            ->where([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Chief Executive Officer'
            ])
            ->first();

        if($role) {
            $userDetails->assignRole($role);
        }

        // Get the company plugins related to the user's company and branch
        $companyPlugins = CompanyPlugin::query()
            ->where([
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
            ])
            ->get();

        foreach ($companyPlugins as $companyPlugin) {
            $permissions = Permission::query()
                ->where([
                    'plugin_category_id' => $companyPlugin->plugin->pluginCategory->id,
                    'plugin_id' => $companyPlugin->plugin_id,
                ])
                ->get();

            // Re-assign the permissions to the roles
            foreach ($permissions as $permission) {
                $role->givePermissionTo($permission->name);
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }
}
