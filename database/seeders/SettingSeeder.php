<?php

namespace Database\Seeders;

use App\Models\Admin\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        Setting::query()->insert([
            [
                'key' => 'name',
                'value' => 'Code N Code IT Solutions',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'email',
                'value' => 'info@codencode.ae',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'phone',
                'value' => '+971 50 123 4567',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'address',
                'value' => 'Dubai, United Arab Emirates',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency',
                'value' => 'AED',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'timezone',
                'value' => 'Asia/Dubai',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'date_format',
                'value' => 'd-m-Y',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'time_format',
                'value' => 'h:i A',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency_symbol',
                'value' => 'د.إ',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency_position',
                'value' => 'before',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency_decimal_separator',
                'value' => '.',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency_thousand_separator',
                'value' => ',',
                'type' => 'string',
                'group' => 'general',
            ],
            [
                'key' => 'currency_decimal_places',
                'value' => '2',
                'type' => 'number',
                'group' => 'general',
            ],
            [
                'key' => 'currency_decimal_rounding',
                'value' => '0.01',
                'type' => 'number',
                'group' => 'general',
            ],
            [
                'key' => 'currency_decimal_truncate',
                'value' => 2,
                'type' => 'number',
                'group' => 'general',
            ],
            [
                'key' => 'maintenance_mode',
                'value' => false,
                'type' => 'boolean',
                'group' => 'general',
            ]
        ]);
    }
}
