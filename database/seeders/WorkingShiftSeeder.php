<?php

namespace Database\Seeders;

use App\Models\HRM\WorkingShift;
use Illuminate\Database\Seeder;

class WorkingShiftSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        WorkingShift::query()->insert([
            [
                'name' => 'Morning Shift',
                'start_time' => '08:00:00',
                'end_time' => '14:00:00',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
                'name' => 'Evening Shift',
                'start_time' => '16:00:00',
                'end_time' => '00:00:00',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now()
            ],
            [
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
