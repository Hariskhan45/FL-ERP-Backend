<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\HRM\WorkingShift;
use App\Models\User;
use Illuminate\Database\Seeder;

class WorkingShiftSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $userDetails = User::query()->where('email', 'anwar@gmail.com')->first();
        WorkingShift::query()->insert([
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Morning Shift',
                'start_time' => '08:00:00',
                'end_time' => '14:00:00',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Evening Shift',
                'start_time' => '16:00:00',
                'end_time' => '00:00:00',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'company_id' => $userDetails->registeredCompany->id,
                'branch_id' => $userDetails->registeredBranch->id,
                'name' => 'Night Shift',
                'start_time' => '00:00:00',
                'end_time' => '08:00:00',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ],
        ]);
    }
}
