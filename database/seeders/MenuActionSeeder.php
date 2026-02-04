<?php

namespace Database\Seeders;

use App\Models\General\Menu;
use App\Models\General\MenuAction;
use App\Models\General\Module;
use Illuminate\Database\Seeder;

class MenuActionSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $actionList = [
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Category', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Units', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Assets', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Raw Products', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Product Assembly', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Productions', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ],
            [
                'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id,
                'menu_id' => Menu::query()->where(['name' => 'Fillings', 'plugin_id' => Module::query()->where('name', 'Inventory')->first()->id])->first()->id,
                'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
            ]
        ];

        foreach ($actionList as $action) {
            $entry = [
                'plugin_id' => $action['plugin_id'],
                'menu_id' => $action['menu_id'],
            ];
            foreach ($action['actions'] as $act) {
                $entry['name'] = $act;
                MenuAction::query()->create($entry);
            }
        }
    }
}
