<?php

namespace Database\Seeders\MenuSeeder;

use App\Models\General\Plugin;
use App\Models\General\PluginCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PluginSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        $pluginCategoryData = [
            [
                'name' => 'Website',
                'children' => [
                    [
                        'name' => 'Website',
                        'description' => 'Enterprise website builder',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'eCommerce',
                        'description' => 'Sell your products online',
                        'dependent_plugin_ids' => json_encode(['Website']),
                    ],
                    [
                        'name' => 'Blog',
                        'description' => 'Publish blog posts, announces, news',
                        'dependent_plugin_ids' => json_encode(['Website']),
                    ],
                    [
                        'name' => 'Forum',
                        'description' => 'Manage a forum with FAQ and Q&A',
                        'dependent_plugin_ids' => json_encode(['Website']),
                    ],
                    [
                        'name' => 'eLearning',
                        'description' => 'Manage and publish courses',
                        'dependent_plugin_ids' => json_encode(['Website']),
                    ],
                    [
                        'name' => 'Live Chat',
                        'description' => 'Chat with your website visitors',
                        'dependent_plugin_ids' => json_encode(['Website']),
                    ],
                ]
            ],
            [
                'name' => 'Sales',
                'children' => [
                    [
                        'name' => 'CRM',
                        'description' => 'Track leads and close opportunities',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Sales',
                        'description' => 'From quotations to invoices',
                        'dependent_plugin_ids' => json_encode(['CRM']),
                    ],
                    [
                        'name' => 'Point of Sale',
                        'description' => 'Touchscreen interface for shops',
                        'dependent_plugin_ids' => json_encode(['CRM', 'Sales']),
                    ],
                    [
                        'name' => 'Subscriptions',
                        'description' => 'Generate recurring invoices',
                        'dependent_plugin_ids' => json_encode(['Sales']),
                    ],
                ]
            ],
            [
                'name' => 'Accounting',
                'children' => [
                    [
                        'name' => 'Finance',
                        'description' => 'Financial and analytic accounting',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Invoicing',
                        'description' => 'Send Invoices and Track Payments',
                        'dependent_plugin_ids' => json_encode(['Accounting']),
                    ],
                    [
                        'name' => 'Expenses',
                        'description' => 'Submit, validate and re-invoice expenses',
                        'dependent_plugin_ids' => json_encode(['Accounting']),
                    ],
                    [
                        'name' => 'Documents',
                        'description' => 'Document management',
                        'dependent_plugin_ids' => json_encode(['Accounting']),
                    ],
                    [
                        'name' => 'Sign',
                        'description' => 'Send documents to sign online',
                        'dependent_plugin_ids' => json_encode(['Documents']),
                    ],
                ]
            ],
            [
                'name' => 'Inventory',
                'children' => [
                    [
                        'name' => 'Inventory',
                        'description' => 'Manage your stock and logistics',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Manufacturing',
                        'description' => 'Manufacturing Orders and BOMs',
                        'dependent_plugin_ids' => json_encode(['Inventory']),
                    ],
                    [
                        'name' => 'PLM',
                        'description' => 'Product Lifecycle Management',
                        'dependent_plugin_ids' => json_encode(['Inventory', 'Manufacturing']),
                    ],
                    [
                        'name' => 'Quality',
                        'description' => 'Control the quality of your products',
                        'dependent_plugin_ids' => json_encode(['Manufacturing']),
                    ],
                    [
                        'name' => 'Maintenance',
                        'description' => 'Track equipment and manage maintenance requests',
                        'dependent_plugin_ids' => json_encode(['Inventory']),
                    ],
                    [
                        'name' => 'Purchase',
                        'description' => 'Purchase orders, tenders and agreements',
                        'dependent_plugin_ids' => json_encode(['Inventory']),
                    ],
                ]
            ],
            [
                'name' => 'Human Resources',
                'children' => [
                    [
                        'name' => 'Human Resources',
                        'description' => 'manage human resources',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Fleet',
                        'description' => 'Manage your fleet and track costs',
                        'dependent_plugin_ids' => json_encode(['Employees']),
                    ],
                ]
            ],
            [
                'name' => 'Marketing',
                'children' => [
                    [
                        'name' => 'Marketing Automation',
                        'description' => 'Automate mailing campaigns',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Email Marketing',
                        'description' => 'Design, send and track emails',
                        'dependent_plugin_ids' => json_encode(['Marketing Automation']),
                    ],
                    [
                        'name' => 'SMS Marketing',
                        'description' => 'Design, send and track SMS',
                        'dependent_plugin_ids' => json_encode(['Marketing Automation']),
                    ],
                    [
                        'name' => 'Social Marketing',
                        'description' => 'Publish on social networks',
                        'dependent_plugin_ids' => json_encode(['Marketing Automation']),
                    ],
                ]
            ],
            [
                'name' => 'Services',
                'children' => [
                    [
                        'name' => 'Projects',
                        'description' => 'Organize, plan and track projects',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Field Service',
                        'description' => 'Schedule & Dispatch Technicians',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Helpdesk',
                        'description' => 'Track, prioritize, and solve customer tickets',
                        'dependent_plugin_ids' => json_encode(['Field Service']),
                    ],
                    [
                        'name' => 'Planning',
                        'description' => 'Schedule your resources, projects & tasks',
                        'dependent_plugin_ids' => json_encode(['Field Service']),
                    ],
                    [
                        'name' => 'Contracts',
                        'description' => 'Contract, Subscription, Recurring revenues',
                        'dependent_plugin_ids' => json_encode(['Field Service']),
                    ],
                    [
                        'name' => 'Appointments',
                        'description' => 'Schedule appointments with clients',
                        'dependent_plugin_ids' => json_encode(['Field Service']),
                    ],
                ]
            ],
            [
                'name' => 'Statistics',
                'children' => [
                    [
                        'name' => 'Reporting',
                        'description' => 'Create & View report',
                        'dependent_plugin_ids' => null,
                    ],
                    [
                        'name' => 'Forecast',
                        'description' => 'Predict your future business performance',
                        'dependent_plugin_ids' => json_encode(['Reporting']),
                    ],
                ]
            ]
        ];

        PluginCategory::query()->truncate();
        Plugin::query()->truncate();

        $newPluginMap = [];

        foreach ($pluginCategoryData as $categoryData) {
            $category = PluginCategory::query()->create([
                'name' => $categoryData['name'],
                'translation_key' => Str::slug($categoryData['name'], '_'),
                'slug' => Str::slug($categoryData['name']) . '-' . strtotime(now()),
                'description' => $categoryData['description'] ?? null
            ]);

            foreach ($categoryData['children'] as $pluginData) {
                $plugin = Plugin::query()->create([
                    'name' => $pluginData['name'],
                    'translation_key' => Str::slug($pluginData['name'], '_'),
                    'slug' => Str::slug($pluginData['name']) . '-' . strtotime(now()),
                    'description' => $pluginData['description'] ?? null,
                    'plugin_type_id' => $category->id
                ]);
                $newPluginMap[$pluginData['name']] = $plugin->id;
            }
        }

        foreach ($pluginCategoryData as $categoryData) {
            $category = PluginCategory::query()->where('name', $categoryData['name'])->first();
            foreach ($categoryData['children'] as $pluginData) {
                $plugin = Plugin::query()->where('name', $pluginData['name'])->where('plugin_type_id', $category->id)->first();
                if (isset($pluginData['dependent_plugin_ids'])) {
                    $dependentPluginNames = json_decode($pluginData['dependent_plugin_ids'], true);
                    $dependentPluginIds = [];
                    foreach ($dependentPluginNames as $name) {
                        if (isset($newPluginMap[$name])) {
                            $dependentPluginIds[] = $newPluginMap[$name];
                        }
                    }
                    $plugin->update(['dependent_plugin_ids' => implode(',', $dependentPluginIds)]);
                }
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }
}
