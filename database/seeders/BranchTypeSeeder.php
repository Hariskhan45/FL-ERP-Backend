<?php

namespace Database\Seeders;

use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\Department;
use App\Models\User;
use App\Models\UserLoginRule;
use App\Models\Workspace\BranchType;
use App\Models\Workspace\CompanySubType;
use App\Models\Workspace\CompanyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class BranchTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'suhaibzia786@gmail.com')->first();

        $branches = [
            ['name' => 'Head Office'],
            ['name' => 'Branch Office'],
            ['name' => 'Warehouse'],
            ['name' => 'Factory'],
            ['name' => 'Other'],
        ];

        foreach ($branches as $branch) {
            BranchType::query()->create([
                ...$branch,
                'created_by' => $userDetails->id,
                'updated_by' => $userDetails->id,
            ]);
        }
    }
}
