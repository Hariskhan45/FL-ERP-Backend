<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProjectMenuSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $projectMenu = [
            'Projects' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/projects',
                    'children' => [],
                    'actions' => [],
                ],
                [
                    'name' => 'BOQs',
                    'translation_key' => 'boqs',
                    'is_active' => true,
                    'route' => '/apps/projects/boqs',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                ],
                [
                    'name' => 'Project List',
                    'translation_key' => 'project_list',
                    'is_active' => true,
                    'route' => '/apps/projects/project-list',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Clients',
                            'translation_key' => 'clients',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/clients',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                        ],
                        [
                            'name' => 'Consultants',
                            'translation_key' => 'consultants',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/consultants',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                        ],
                        [
                            'name' => 'Client Type',
                            'translation_key' => 'client_type',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/client-type',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                        ],
                        [
                            'name' => 'Project Type',
                            'translation_key' => 'project_type',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/project-type',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'view-all', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive', 'duplicate', 'print-label', 'copy'],
                        ],
                    ],
                    'actions' => []
                ]
            ],
        ];
    }
}
