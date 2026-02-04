<?php

namespace Database\Seeders\CompanyWiseSeeder\FlaxenPaints;

use App\Models\HRM\Designation;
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
        $anwar = User::query()->where('email', 'anwar@gmail.com')->first();
        $delawar = User::query()->where('email', 'Delawarshah8@gmail.com')->first();
        $hazrat = User::query()->where('email', 'hazrat@flaxenpaints.com')->first();
        $saleperson = User::query()->where('email', 'sales1@flaxenpaints.com')->first();
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        // Fetch all roles assigned to the user
        $ceo = Role::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
                'name' => 'Chief Executive Officer'
            ])
            ->first();
        $anwar->assignRole($ceo);
        $admin = Role::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
                'name' => 'Admin'
            ])
            ->first();
        $employee = Role::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
                'name' => 'Employee'
            ])
            ->first();
        $generalManager = Role::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
                'name' => 'General Manager'
            ])
            ->first();
        $hazrat->assignRole([$generalManager, $employee]);
        $delawar->assignRole([$admin, $employee]);
        $saleExecutive = Role::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
                'name' => 'Sales Executive'
            ])
            ->first();
        $saleperson->assignRole($saleExecutive);

        // Get the company plugins related to the user's company and branch
        $companyPlugins = CompanyPlugin::query()
            ->where([
                'company_id' => $anwar->registeredCompany->id,
                'branch_id' => $anwar->registeredBranch->id,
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
                if ($permission->menu_id == 58 and $permission->plugin_id == 8) {
                    $saleExecutive->givePermissionTo($permission->name);
                }

                $ceo->givePermissionTo($permission->name);
                $admin->givePermissionTo($permission->name);
                $generalManager->givePermissionTo($permission->name);
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }
}
