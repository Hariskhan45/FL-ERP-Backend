<?php

namespace Database\Seeders\CompanyWiseSeeder\FlaxenPaints;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use App\Models\Workspace\CompanyPlugin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class CompanyPluginSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'anwar@gmail.com')->first();
        $plugins = [
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 11, // Accounting
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 22, // HRM
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 16, // Inventory
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 17, // Manufacturing
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 21, // Purchases
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 8, // Sales
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 23, // Fleet Management
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 30, // Helpdesk
            ],
            [
                'company_id' => $userDetails->company_id,
                'branch_id' => $userDetails->branch_id,
                'plugin_id' => 34, // Reporting
            ],
        ];

        foreach ($plugins as $plugin) {
            CompanyPlugin::query()->create([
//                'created_by' => $userDetails->id,
//                'updated_by' => $userDetails->id,
                ...$plugin,
            ]);
        }
    }
}
