<?php

namespace Database\Seeders\MenuSeeder;

use App\Models\General\Menu;
use App\Models\General\MenuAction;
use App\Models\General\Plugin;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MenuSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $menus = [
            'Finance' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/accounting',
                    'children' => [],
                    'actions' => ['filter', 'revenue-chart-card', 'recent-transaction-card', 'all-statistic-cards', 'profit-expenses-statistic-card', 'account-receivable-payable-card'],
                ],
                [
                    'name' => 'Accounts',
                    'translation_key' => 'accounts',
                    'is_active' => true,
                    'route' => '/apps/accounting/accounts',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'General Journal',
                    'translation_key' => 'general_journal',
                    'is_active' => true,
                    'route' => '/apps/accounting/general-journal',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],

                [
                    'name' => 'Cheques',
                    'translation_key' => 'cheques',
                    'is_active' => true,
                    'route' => '/apps/accounting/cheques',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'General Voucher',
                    'translation_key' => 'general_voucher',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Payment Voucher',
                            'translation_key' => 'payment_voucher',
                            'is_active' => true,
                            'route' => '/apps/accounting/general-voucher/payment-voucher',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Receipt Voucher',
                            'translation_key' => 'receipt_voucher',
                            'is_active' => true,
                            'route' => '/apps/accounting/general-voucher/receipt-voucher',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                    ],
                    'actions' => []
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Accounting Settings',
                            'translation_key' => 'accounting_settings',
                            'is_active' => true,
                            'route' => '/apps/accounting/configuration/accounting-settings',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                        ],
                        [
                            'name' => 'Payment Methods',
                            'translation_key' => 'payment_methods',
                            'is_active' => true,
                            'route' => '/apps/accounting/configuration/online-payments/payment-methods',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Bank Accounts',
                            'translation_key' => 'bank_accounts',
                            'is_active' => true,
                            'route' => null,
                            'children' => [
                                [
                                    'name' => 'Banks',
                                    'translation_key' => 'banks',
                                    'is_active' => true,
                                    'route' => null,
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                                [
                                    'name' => 'Bank Accounts',
                                    'translation_key' => 'bank_accounts',
                                    'is_active' => true,
                                    'route' => null,
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                            ],
                            'actions' => [],
                        ],
                    ],
                    'actions' => [],
                ],
            ],
            'Human Resources' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/hrm',
                    'children' => [],
                    'actions' => ['filter'],
                ],
                [
                    'name' => 'Employees',
                    'translation_key' => 'employees',
                    'is_active' => true,
                    'route' => '/apps/hrm/employees',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Payroll',
                    'translation_key' => 'payrolls',
                    'is_active' => true,
                    'route' => '/apps/hrm/payroll',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Loans',
                    'translation_key' => 'loans',
                    'is_active' => true,
                    'route' => '/apps/hrm/loans',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Commissions',
                    'translation_key' => 'commissions',
                    'is_active' => true,
                    'route' => '/apps/hrm/commissions',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Advance Salaries',
                    'translation_key' => 'advance_salaries',
                    'is_active' => true,
                    'route' => '/apps/hrm/advance-salaries',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Departments',
                            'translation_key' => 'departments',
                            'is_active' => true,
                            'route' => '/apps/hrm/configuration/departments',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Work Locations',
                            'translation_key' => 'work_locations',
                            'is_active' => true,
                            'route' => '/apps/hrm/configuration/work-locations',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Working Schedules',
                            'translation_key' => 'working_schedules',
                            'is_active' => true,
                            'route' => '/apps/hrm/configuration/working-schedules',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Departure Reasons',
                            'translation_key' => 'departure_reasons',
                            'is_active' => true,
                            'route' => '/apps/hrm/configuration/departure-reasons',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Permissions',
                            'translation_key' => 'permissions',
                            'is_active' => true,
                            'route' => '/apps/hrm/configuration/permissions',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Recruitments',
                            'translation_key' => 'recruitments',
                            'is_active' => true,
                            'route' => null,
                            'children' => [
                                [
                                    'name' => 'Skill Types',
                                    'translation_key' => 'skill_types',
                                    'is_active' => true,
                                    'route' => '/apps/hrm/configuration/recruitments/skill-types',
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                                [
                                    'name' => 'Job Positions',
                                    'translation_key' => 'job_positions',
                                    'is_active' => true,
                                    'route' => '/apps/hrm/configuration/recruitments/job-positions',
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                                [
                                    'name' => 'Employment Types',
                                    'translation_key' => 'employment_types',
                                    'is_active' => true,
                                    'route' => '/apps/hrm/configuration/recruitments/employment-types',
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                            ],
                            'actions' => [],
                        ],
                        [
                            'name' => 'Localization',
                            'translation_key' => 'localization',
                            'is_active' => true,
                            'route' => null,
                            'children' => [
                                [
                                    'name' => 'Countries',
                                    'translation_key' => 'countries',
                                    'is_active' => true,
                                    'route' => null,
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                                [
                                    'name' => 'States',
                                    'translation_key' => 'states',
                                    'is_active' => true,
                                    'route' => null,
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                                [
                                    'name' => 'Cities',
                                    'translation_key' => 'cities',
                                    'is_active' => true,
                                    'route' => null,
                                    'children' => [],
                                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                                ],
                            ],
                            'actions' => [],
                        ],
                    ]
                ],
            ],
            'Fleet' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/fleet',
                    'children' => [],
                    'actions' => ['filter'],
                ],
                [
                    'name' => 'Fleet',
                    'translation_key' => 'fleet',
                    'is_active' => true,
                    'route' => '/apps/fleet/receptions',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
            ],
            'Helpdesk' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/admin/helpdesk',
                    'children' => [],
                    'actions' => ['filter'],
                ],
                [
                    'name' => 'Receptions',
                    'translation_key' => 'receptions',
                    'is_active' => true,
                    'route' => '/apps/admin/helpdesk/receptions',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
            ],
            'Projects' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/projects',
                    'children' => [],
                    'actions' => ['filter'],
                ],
                [
                    'name' => 'BOQs',
                    'translation_key' => 'boqs',
                    'is_active' => true,
                    'route' => '/apps/projects/boqs',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                ],
                [
                    'name' => 'Project List',
                    'translation_key' => 'project_list',
                    'is_active' => true,
                    'route' => '/apps/projects/project-list',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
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
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                        ],
                        [
                            'name' => 'Consultants',
                            'translation_key' => 'consultants',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/consultants',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                        ],
                        [
                            'name' => 'Client Type',
                            'translation_key' => 'client_type',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/client-type',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                        ],
                        [
                            'name' => 'Project Type',
                            'translation_key' => 'project_type',
                            'is_active' => true,
                            'route' => '/apps/projects/configuration/project-type',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive'],
                        ],
                    ],
                    'actions' => []
                ]
            ],
            'Inventory' => [
                [
                    'name' => 'Overviews',
                    'translation_key' => 'overviews',
                    'is_active' => true,
                    'route' => '/apps/inventory',
                    'children' => [],
                    'actions' => ['filter', 'total-product-card', 'finish-good-card', 'cost-value-card', 'total-purchase-card', 'product-detail-card', 'recent-purchases-card']
                ],
                [
                    'name' => 'Products',
                    'translation_key' => 'products',
                    'is_active' => true,
                    'route' => '/apps/inventory/products',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Warehouses',
                            'translation_key' => 'warehouses',
                            'is_active' => true,
                            'route' => '/apps/inventory/configuration/warehouses',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Categories',
                            'translation_key' => 'categories',
                            'is_active' => true,
                            'route' => '/apps/inventory/configuration/categories',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Unit of Measure',
                            'translation_key' => 'unit_of_measure',
                            'is_active' => true,
                            'route' => '/apps/inventory/configuration/unit-of-measure',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                    ],
                    'actions' => [],
                ],
            ],
            'Manufacturing' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/manufacturing',
                    'children' => [],
                    'actions' => ['filter', 'total-formula-card', 'total-produced-qty-card', 'total-filling-qty-card', 'wastage-card', 'recent-fillings-card', 'recent-wastage-card']
                ],
                [
                    'name' => 'Formula',
                    'translation_key' => 'formula',
                    'is_active' => true,
                    'route' => '/apps/manufacturing/formula',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Production',
                    'translation_key' => 'production',
                    'is_active' => true,
                    'route' => '/apps/manufacturing/production',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Fillings',
                    'translation_key' => 'fillings',
                    'is_active' => true,
                    'route' => '/apps/manufacturing/fillings',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Wastage',
                    'translation_key' => 'wastage',
                    'is_active' => true,
                    'route' => '/apps/manufacturing/wastage',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
            ],
            'Sales' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/sales',
                    'children' => [],
                    'actions' => ['filter']
                ],
                [
                    'name' => 'Quotations',
                    'translation_key' => 'quotations',
                    'is_active' => true,
                    'route' => '/apps/sales/quotations',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Delivery Notes',
                    'translation_key' => 'delivery_notes',
                    'is_active' => true,
                    'route' => '/apps/sales/delivery-notes',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Sale Invoices',
                    'translation_key' => 'sale_invoices',
                    'is_active' => true,
                    'route' => '/apps/sales/invoices',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Credit Notes',
                    'translation_key' => 'credit_notes',
                    'is_active' => true,
                    'route' => '/apps/sales/credit-notes',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Customer Payments',
                    'translation_key' => 'customer_payments',
                    'is_active' => true,
                    'route' => '/apps/sales/payments',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Customers',
                            'translation_key' => 'customers',
                            'is_active' => true,
                            'route' => '/apps/sales/configuration/customers',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                        [
                            'name' => 'Sales Teams',
                            'translation_key' => 'sales_teams',
                            'is_active' => true,
                            'route' => '/apps/sales/configuration/sales-teams',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                    ],
                    'actions' => [],
                ],
            ],
            'Purchase' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/purchase',
                    'children' => [],
                    'actions' => ['filter', 'total-vendor-card', 'total-purchase-card', 'total-discount-card', 'total-purchase-product-card', 'monthly-purchase-card', 'top-10-purchase-card', 'top-10-vendor-tab', 'top-10-item-tab', 'recent-purchases-card']
                ],
                [
                    'name' => 'Purchase Requisition',
                    'translation_key' => 'purchase_requisition',
                    'is_active' => true,
                    'route' => '/apps/purchase/purchase-requisition',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Local Purchase Order',
                    'translation_key' => 'local_purchase_order',
                    'is_active' => true,
                    'route' => '/apps/purchase/lpo',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Good Receive Note',
                    'translation_key' => 'good_receive_note',
                    'is_active' => true,
                    'route' => '/apps/purchase/grn',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Vendor Bills',
                    'translation_key' => 'vendor_bills',
                    'is_active' => true,
                    'route' => '/apps/purchase/bills',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Debit Note',
                    'translation_key' => 'debit_note',
                    'is_active' => true,
                    'route' => '/apps/purchase/debit-note',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Vendor Payments',
                    'translation_key' => 'vendor_payments',
                    'is_active' => true,
                    'route' => '/apps/purchase/payments',
                    'children' => [],
                    'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                ],
                [
                    'name' => 'Configuration',
                    'translation_key' => 'configuration',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Vendors',
                            'translation_key' => 'vendors',
                            'is_active' => true,
                            'route' => '/apps/purchase/configuration/vendor',
                            'children' => [],
                            'actions' => ['create', 'view-detail', 'update', 'delete', 'print-all', 'export', 'email', 'print-detail', 'archive', 'unarchive']
                        ],
                    ],
                    'actions' => [],
                ],
            ],
            'Reporting' => [
                [
                    'name' => 'Overview',
                    'translation_key' => 'overview',
                    'is_active' => true,
                    'route' => '/apps/reporting',
                    'children' => [],
                    'actions' => ['filter']
                ],
                [
                    'name' => 'Stocks',
                    'translation_key' => 'stocks',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Finish Goods',
                            'translation_key' => 'finish_goods',
                            'is_active' => true,
                            'route' => '/apps/reporting/stocks/finish-goods',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                        [
                            'name' => 'Raw Materials',
                            'translation_key' => 'raw_materials',
                            'is_active' => true,
                            'route' => '/apps/reporting/stocks/raw-materials',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                        [
                            'name' => 'Stock Valuation',
                            'translation_key' => 'stock_valuation',
                            'is_active' => true,
                            'route' => '/apps/reporting/stocks/stock-valuation',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                        [
                            'name' => 'Stock Ageing',
                            'translation_key' => 'stock_ageing',
                            'is_active' => true,
                            'route' => '/apps/reporting/stocks/stock-ageing',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                    ],
                    'actions' => []
                ],
                [
                    'name' => 'Sales',
                    'translation_key' => 'sales',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Customer Statement',
                            'translation_key' => 'customer_statement',
                            'is_active' => true,
                            'route' => '/apps/reporting/sales/customers/statement',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                        [
                            'name' => 'Customer Account',
                            'translation_key' => 'customer_account',
                            'is_active' => true,
                            'route' => '/apps/reporting/sales/customers/account',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                    ],
                    'actions' => []
                ],
                [
                    'name' => 'Purchases',
                    'translation_key' => 'purchases',
                    'is_active' => true,
                    'route' => null,
                    'children' => [
                        [
                            'name' => 'Vendor Statement',
                            'translation_key' => 'vendor_statement',
                            'is_active' => true,
                            'route' => '/apps/reporting/purchases/vendors/statement',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                        [
                            'name' => 'Vendor Account',
                            'translation_key' => 'vendor_account',
                            'is_active' => true,
                            'route' => '/apps/reporting/purchases/vendors/account',
                            'children' => [],
                            'actions' => ['view-all', 'print-all', 'export', 'email']
                        ],
                    ],
                    'actions' => []
                ],
                [
                    'name' => 'Receptions',
                    'translation_key' => 'receptions',
                    'is_active' => true,
                    'route' => '/apps/reporting/receptions',
                    'children' => [],
                    'actions' => ['view-all', 'print-all', 'export', 'email']
                ],
            ],
        ];

        Menu::query()->truncate();
        MenuAction::query()->truncate();
        $userDetails = User::query()->where('email', 'suhaibzia786@gmail.com')->first();
        foreach ($menus as $plugin => $menu) {
            $pluginDetail = Plugin::query()->where('name', $plugin)->first();
            if ($pluginDetail) {
                foreach ($menu as $menuItem) {
                    $this->createMenu($menuItem, $pluginDetail, $userDetails, null);
                }
            }
        }
    }

    private function createMenu(array $menuItem, $plugin, $userDetails, ?int $parentId): void
    {
        $menu = new Menu([
            'name' => $menuItem['name'],
            'slug' => Str::slug($menuItem['name']) . '-' . now()->timestamp . '-' . rand(1000, 9999),
            'translation_key' => $menuItem['translation_key'],
            'is_active' => $menuItem['is_active'],
            'route' => $menuItem['route'],
            'plugin_id' => $plugin->id,
            'parent_id' => $parentId,
            'created_by' => $userDetails->id,
            'updated_by' => $userDetails->id,
        ]);

        $menu->save();
        if (isset($menuItem['actions'])) {
            foreach ($menuItem['actions'] as $action) {
                $menu->actions()->create([
                    'name' => $action,
                    'plugin_id' => $plugin->id,
                    'plugin_category_id' => $plugin->plugin_type_id
                ]);
            }
        }
        foreach ($menuItem['children'] as $child) {
            $this->createMenu($child, $plugin, $userDetails, $menu->id);
        }
    }
}
