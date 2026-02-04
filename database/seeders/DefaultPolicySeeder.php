<?php

namespace Database\Seeders;

use App\Models\Admin\Permission;
use App\Models\Admin\Policy;
use App\Models\Admin\UserPolicyAssignment;
use App\Models\User;
use App\Models\Workspace\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DefaultPolicySeeder extends Seeder
{
    /**
     * Create default policies with permissions and assign to users.
     *
     * Run after PolicyPermissionSeeder:
     * php artisan db:seed --class=PolicyPermissionSeeder
     * php artisan db:seed --class=DefaultPolicySeeder
     *
     * Users to assign:
     * - Anwar Shah: CEO (Full Access)
     * - Anup Raghuram Hegde: Salesperson
     * - Hazrat Gul: Finance Manager
     * - Dilawar Shah: Product, Procurement, and Sales handler
     */
    public function run(): void
    {
        // Get the first company (or create a default one for seeding)
        $company = Company::first();

        if (!$company) {
            $this->command->warn('No company found. Please create a company first or run this seeder after company setup.');
            return;
        }

        $policies = $this->getPoliciesDefinition();

        foreach ($policies as $policyData) {
            $permissions = $policyData['permissions'];
            unset($policyData['permissions']);

            // Create or update policy
            $policy = Policy::updateOrCreate(
                ['slug' => $policyData['slug'], 'company_id' => $company->id],
                array_merge($policyData, [
                    'company_id' => $company->id,
                    'is_active' => true,
                    'created_by' => 1,
                    'updated_by' => 1,
                ])
            );

            // Sync permissions
            $permissionSync = [];
            foreach ($permissions as $permissionName => $level) {
                $permission = Permission::where('name', $permissionName)->first();
                if ($permission) {
                    $permissionSync[$permission->id] = ['level' => $level];
                } else {
                    $this->command->warn("Permission not found: {$permissionName}");
                }
            }

            if (!empty($permissionSync)) {
                $policy->permissions()->sync($permissionSync);
                $policy->update(['permissions_count' => count($permissionSync)]);
            }

            $this->command->info("Created/Updated policy: {$policy->name} with " . count($permissionSync) . " permissions");
        }

        $this->command->info('');
        $this->command->info('Default policies seeded successfully!');
        $this->command->info('');

        // Assign policies to specific users
        $this->assignPoliciesToUsers($company);
    }

    /**
     * Assign policies to specific users.
     */
    private function assignPoliciesToUsers(Company $company): void
    {
        $this->command->info('Assigning policies to users...');

        $userAssignments = [
            // Anwar Shah - CEO (Full Access)
            'Anwar Shah' => ['CEO Full Access'],

            // Anup Raghuram Hegde - Salesperson
            'Anup Raghuram Hegde' => ['Sales Policy', 'CRM Policy'],

            // Hazrat Gul - Finance Manager
            'Hazrat Gul' => ['Finance Manager', 'Reporting Policy'],

            // Dilawar Shah - Product, Procurement, and Sales handler
            'Dilawar Shah' => ['Production Policy', 'Formulation Policy', 'Procurement Policy', 'Sales Policy', 'Stock Policy'],
        ];

        foreach ($userAssignments as $userName => $policyNames) {
            $user = User::where('name', 'like', "%{$userName}%")->first();

            if (!$user) {
                $this->command->warn("User not found: {$userName}");
                continue;
            }

            foreach ($policyNames as $policyName) {
                $policy = Policy::where('name', $policyName)
                    ->where('company_id', $company->id)
                    ->first();

                if (!$policy) {
                    $this->command->warn("Policy not found: {$policyName}");
                    continue;
                }

                // Check if assignment already exists
                $existingAssignment = UserPolicyAssignment::where('user_id', $user->id)
                    ->where('policy_id', $policy->id)
                    ->whereNull('deleted_at')
                    ->first();

                if ($existingAssignment) {
                    $this->command->info("  - {$userName} already has policy: {$policyName}");
                    continue;
                }

                // Create assignment
                UserPolicyAssignment::create([
                    'user_id' => $user->id,
                    'policy_id' => $policy->id,
                    'assigned_by' => 1, // System/Admin
                    'is_active' => true,
                    'status' => 'active',
                    'assigned_at' => now(),
                    'expires_at' => null, // Never expires
                    'notes' => "Assigned via seeder on " . now()->format('Y-m-d H:i:s'),
                ]);

                $this->command->info("  + Assigned '{$policyName}' to {$userName}");
            }
        }

        $this->command->info('');
        $this->command->info('User policy assignments completed!');
    }

    /**
     * Get all policies definition.
     */
    private function getPoliciesDefinition(): array
    {
        return [
            // ==========================================
            // CEO FULL ACCESS POLICY
            // ==========================================
            [
                'name' => 'CEO Full Access',
                'slug' => 'ceo-full-access',
                'description' => 'Complete system access with all permissions at approve level - CEO/Owner access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 100,
                'icon' => 'crown',
                'color' => 'gold',
                'permissions' => $this->getAllPermissions('approve'),
            ],

            // ==========================================
            // SALES POLICY
            // ==========================================
            [
                'name' => 'Sales Policy',
                'slug' => 'sales-policy',
                'description' => 'Sales operations access - customers, quotations, orders, invoices, payments',
                'is_system' => true,
                'is_default' => false,
                'priority' => 50,
                'icon' => 'shopping-cart',
                'color' => 'cyan',
                'permissions' => [
                    // Customers
                    'sales.customers.view' => 'read',
                    'sales.customers.create' => 'write',
                    'sales.customers.update' => 'write',
                    'sales.customer_types.view' => 'read',

                    // Quotations
                    'sales.quotations.view' => 'read',
                    'sales.quotations.create' => 'write',
                    'sales.quotations.update' => 'write',
                    'sales.quotations.delete' => 'write',

                    // Sale Orders
                    'sales.sale_orders.view' => 'read',
                    'sales.sale_orders.create' => 'write',
                    'sales.sale_orders.update' => 'write',

                    // Delivery Notes
                    'sales.delivery_notes.view' => 'read',
                    'sales.delivery_notes.create' => 'write',
                    'sales.delivery_notes.update' => 'write',

                    // Invoices
                    'sales.sale_invoices.view' => 'read',
                    'sales.sale_invoices.create' => 'write',
                    'sales.sale_invoices.update' => 'write',

                    // Payments
                    'sales.customer_payments.view' => 'read',
                    'sales.customer_payments.create' => 'write',

                    // Credit Notes
                    'sales.credit_notes.view' => 'read',

                    // Inventory (read-only for sales)
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.sales_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // PRODUCTION POLICY
            // ==========================================
            [
                'name' => 'Production Policy',
                'slug' => 'production-policy',
                'description' => 'Production and manufacturing operations access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 55,
                'icon' => 'industry',
                'color' => 'orange',
                'permissions' => [
                    // Productions
                    'manufacturing.productions.view' => 'read',
                    'manufacturing.productions.create' => 'write',
                    'manufacturing.productions.update' => 'write',
                    'manufacturing.productions.update_status' => 'write',
                    'manufacturing.productions.delete' => 'delete',

                    // Fillings
                    'manufacturing.fillings.view' => 'read',
                    'manufacturing.fillings.create' => 'write',
                    'manufacturing.fillings.update' => 'write',

                    // Wastages
                    'manufacturing.wastages.view' => 'read',
                    'manufacturing.wastages.manage' => 'write',

                    // Pipelines
                    'manufacturing.pipelines.view' => 'read',
                    'manufacturing.pipelines.manage' => 'write',

                    // Batch Sale Prices
                    'manufacturing.batch_sale_prices.view' => 'read',
                    'manufacturing.batch_sale_prices.manage' => 'write',

                    // Formulations (read-only for production)
                    'manufacturing.formulations.view' => 'read',
                    'manufacturing.formula_types.view' => 'read',
                    'manufacturing.formula_versions.view' => 'read',

                    // Inventory
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.manufacturing_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // FORMULATION POLICY
            // ==========================================
            [
                'name' => 'Formulation Policy',
                'slug' => 'formulation-policy',
                'description' => 'Formula/recipe management and cost optimization access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 55,
                'icon' => 'flask',
                'color' => 'purple',
                'permissions' => [
                    // Formulations
                    'manufacturing.formulations.view' => 'read',
                    'manufacturing.formulations.create' => 'write',
                    'manufacturing.formulations.update' => 'write',
                    'manufacturing.formulations.delete' => 'delete',

                    // Formula Types
                    'manufacturing.formula_types.view' => 'read',
                    'manufacturing.formula_types.manage' => 'write',

                    // Formula Versions
                    'manufacturing.formula_versions.view' => 'read',
                    'manufacturing.formula_versions.manage' => 'write',

                    // Version Ingredients
                    'manufacturing.version_ingredients.view' => 'read',
                    'manufacturing.version_ingredients.manage' => 'write',

                    // Version Costs
                    'manufacturing.version_costs.view' => 'read',
                    'manufacturing.version_costs.manage' => 'write',

                    // Cost Optimization
                    'manufacturing.cost_optimization.view' => 'read',
                    'manufacturing.cost_optimization.manage' => 'write',

                    // Color Codes
                    'manufacturing.color_codes.view' => 'read',
                    'manufacturing.color_codes.manage' => 'write',

                    // Inventory (for raw materials)
                    'inventory.raw_products.view' => 'read',
                    'inventory.product_categories.view' => 'read',
                    'inventory.units.view' => 'read',
                    'inventory.stock.view' => 'read',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.manufacturing_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // DEMAND MODULE / CRM POLICY
            // ==========================================
            [
                'name' => 'CRM Policy',
                'slug' => 'crm-policy',
                'description' => 'Customer Relationship Management - customer interactions, calls, visitors',
                'is_system' => true,
                'is_default' => false,
                'priority' => 45,
                'icon' => 'users',
                'color' => 'teal',
                'permissions' => [
                    // Customers
                    'sales.customers.view' => 'read',
                    'sales.customers.create' => 'write',
                    'sales.customers.update' => 'write',
                    'sales.customer_types.view' => 'read',
                    'sales.customer_types.manage' => 'write',

                    // Quotations
                    'sales.quotations.view' => 'read',
                    'sales.quotations.create' => 'write',
                    'sales.quotations.update' => 'write',

                    // Helpdesk - Received Calls
                    'helpdesk.received_calls.view' => 'read',
                    'helpdesk.received_calls.create' => 'write',
                    'helpdesk.received_calls.manage' => 'write',

                    // Helpdesk - Visitors
                    'helpdesk.visitors.view' => 'read',
                    'helpdesk.visitors.create' => 'write',
                    'helpdesk.visitors.manage' => 'write',

                    // Products (view only for quoting)
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.sales_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // STOCK / INVENTORY POLICY
            // ==========================================
            [
                'name' => 'Stock Policy',
                'slug' => 'stock-policy',
                'description' => 'Inventory and stock management access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 50,
                'icon' => 'warehouse',
                'color' => 'brown',
                'permissions' => [
                    // Raw Products
                    'inventory.raw_products.view' => 'read',
                    'inventory.raw_products.create' => 'write',
                    'inventory.raw_products.update' => 'write',
                    'inventory.raw_products.delete' => 'delete',

                    // Product Categories
                    'inventory.product_categories.view' => 'read',
                    'inventory.product_categories.manage' => 'write',

                    // Units
                    'inventory.units.view' => 'read',
                    'inventory.units.manage' => 'write',

                    // Stock
                    'inventory.stock.view' => 'read',
                    'inventory.stock.adjust' => 'write',

                    // Stock Alerts
                    'inventory.stock_alerts.view' => 'read',

                    // GRN (for receiving goods)
                    'purchase.good_receive_notes.view' => 'read',
                    'purchase.good_receive_notes.create' => 'write',
                    'purchase.good_receive_notes.update' => 'write',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.inventory_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // PROCUREMENT / PURCHASE POLICY
            // ==========================================
            [
                'name' => 'Procurement Policy',
                'slug' => 'procurement-policy',
                'description' => 'Procurement and purchasing operations access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 50,
                'icon' => 'truck',
                'color' => 'indigo',
                'permissions' => [
                    // Vendors
                    'purchase.vendors.view' => 'read',
                    'purchase.vendors.create' => 'write',
                    'purchase.vendors.update' => 'write',
                    'purchase.vendor_types.view' => 'read',

                    // Purchase Requisitions
                    'purchase.purchase_requisitions.view' => 'read',
                    'purchase.purchase_requisitions.create' => 'write',

                    // Purchase Orders
                    'purchase.purchase_orders.view' => 'read',
                    'purchase.purchase_orders.create' => 'write',
                    'purchase.purchase_orders.update' => 'write',

                    // Good Receive Notes
                    'purchase.good_receive_notes.view' => 'read',
                    'purchase.good_receive_notes.create' => 'write',
                    'purchase.good_receive_notes.update' => 'write',

                    // Vendor Bills
                    'purchase.vendor_bills.view' => 'read',
                    'purchase.vendor_bills.create' => 'write',
                    'purchase.vendor_bills.update' => 'write',
                    'procurement.bills.view' => 'read',
                    'procurement.bills.create' => 'write',
                    'procurement.bills.update' => 'write',

                    // Vendor Payments
                    'purchase.vendor_payments.view' => 'read',
                    'procurement.payments.view' => 'read',
                    'procurement.payments.create' => 'write',

                    // Debit Notes
                    'purchase.debit_notes.view' => 'read',

                    // Inventory
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.purchase_reports.view' => 'read',
                ],
            ],

            // ==========================================
            // REPORTING POLICY
            // ==========================================
            [
                'name' => 'Reporting Policy',
                'slug' => 'reporting-policy',
                'description' => 'Access to view all reports and dashboards',
                'is_system' => true,
                'is_default' => false,
                'priority' => 40,
                'icon' => 'chart-bar',
                'color' => 'blue',
                'permissions' => [
                    // All Reports
                    'reports.dashboard.view' => 'read',
                    'reports.sales_reports.view' => 'read',
                    'reports.purchase_reports.view' => 'read',
                    'reports.financial_reports.view' => 'read',
                    'reports.inventory_reports.view' => 'read',
                    'reports.manufacturing_reports.view' => 'read',
                    'reports.hrm_reports.view' => 'read',
                    'reports.exports.create' => 'write',

                    // Finance reports
                    'finance.reports.view' => 'read',

                    // View data for reporting context
                    'sales.customers.view' => 'read',
                    'sales.sale_orders.view' => 'read',
                    'sales.sale_invoices.view' => 'read',
                    'purchase.vendors.view' => 'read',
                    'purchase.purchase_orders.view' => 'read',
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',
                    'manufacturing.productions.view' => 'read',
                ],
            ],

            // ==========================================
            // FINANCE MANAGER POLICY
            // ==========================================
            [
                'name' => 'Finance Manager',
                'slug' => 'finance-manager',
                'description' => 'Finance and accounting management access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 60,
                'icon' => 'dollar-sign',
                'color' => 'green',
                'permissions' => [
                    // Chart of Accounts
                    'finance.accounts.view' => 'read',
                    'finance.accounts.create' => 'write',
                    'finance.accounts.update' => 'write',
                    'finance.accounts.delete' => 'delete',

                    // Account Types
                    'finance.account_types.view' => 'read',
                    'finance.account_types.manage' => 'write',

                    // Transactions
                    'finance.transactions.view' => 'read',
                    'finance.transactions.create' => 'approve',

                    // Banks
                    'finance.banks.view' => 'read',
                    'finance.banks.manage' => 'write',

                    // Bank Accounts
                    'finance.bank_accounts.view' => 'read',
                    'finance.bank_accounts.manage' => 'write',

                    // Currencies
                    'finance.currencies.view' => 'read',
                    'finance.currencies.manage' => 'write',

                    // Tax Categories
                    'finance.tax_categories.view' => 'read',
                    'finance.tax_categories.manage' => 'write',

                    // Payment Methods
                    'finance.payment_methods.view' => 'read',
                    'finance.payment_methods.manage' => 'write',

                    // Expenses
                    'finance.expenses.view' => 'read',
                    'finance.expenses.create' => 'write',
                    'finance.expenses.approve' => 'approve',

                    // Internal Transfers
                    'finance.internal_transfers.view' => 'read',
                    'finance.internal_transfers.create' => 'approve',

                    // Cheques
                    'finance.cheques.view' => 'read',
                    'finance.cheques.manage' => 'approve',

                    // Vouchers
                    'finance.payment_vouchers.view' => 'read',
                    'finance.payment_vouchers.create' => 'approve',
                    'finance.receipt_vouchers.view' => 'read',
                    'finance.receipt_vouchers.create' => 'approve',

                    // Financial Reports
                    'finance.reports.view' => 'read',

                    // Payroll
                    'hrm.payroll.view' => 'read',
                    'hrm.payroll.generate' => 'write',
                    'hrm.payroll.process' => 'approve',

                    // Sales/Purchase Financial Data
                    'sales.sale_invoices.view' => 'read',
                    'sales.customer_payments.view' => 'read',
                    'sales.customer_payments.create' => 'approve',
                    'sales.credit_notes.view' => 'read',
                    'sales.credit_notes.create' => 'approve',
                    'purchase.vendor_bills.view' => 'read',
                    'purchase.vendor_payments.view' => 'read',
                    'purchase.vendor_payments.create' => 'approve',
                    'purchase.debit_notes.view' => 'read',
                    'purchase.debit_notes.create' => 'approve',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.financial_reports.view' => 'read',
                    'reports.sales_reports.view' => 'read',
                    'reports.purchase_reports.view' => 'read',
                    'reports.exports.create' => 'write',
                ],
            ],

            // ==========================================
            // HR MANAGER POLICY
            // ==========================================
            [
                'name' => 'HR Manager',
                'slug' => 'hr-manager',
                'description' => 'Human Resources management access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 60,
                'icon' => 'user-friends',
                'color' => 'pink',
                'permissions' => [
                    // Employees
                    'hrm.employees.view' => 'read',
                    'hrm.employees.create' => 'write',
                    'hrm.employees.update' => 'write',
                    'hrm.employees.delete' => 'delete',

                    // Departments
                    'hrm.departments.view' => 'read',
                    'hrm.departments.manage' => 'write',

                    // Designations
                    'hrm.designations.view' => 'read',
                    'hrm.designations.manage' => 'write',

                    // Contracts
                    'hrm.contracts.view' => 'read',
                    'hrm.contracts.create' => 'write',
                    'hrm.contracts.update' => 'write',
                    'hrm.contracts.delete' => 'delete',

                    // Attendance
                    'hrm.attendance.view' => 'read',
                    'hrm.attendance.mark' => 'write',
                    'hrm.attendance.manage' => 'write',

                    // Attendance Policy
                    'hrm.attendance_policy.view' => 'read',
                    'hrm.attendance_policy.manage' => 'write',

                    // Working Shifts
                    'hrm.working_shifts.view' => 'read',
                    'hrm.working_shifts.manage' => 'write',

                    // Work Roster
                    'hrm.work_roster.view' => 'read',
                    'hrm.work_roster.manage' => 'write',

                    // Leave
                    'hrm.leave.view' => 'read',
                    'hrm.leave.apply' => 'write',
                    'hrm.leave.approve' => 'approve',

                    // Leave Types
                    'hrm.leave_types.view' => 'read',
                    'hrm.leave_types.manage' => 'write',

                    // Holidays
                    'hrm.holidays.view' => 'read',
                    'hrm.holidays.manage' => 'write',

                    // Payroll
                    'hrm.payroll.view' => 'read',
                    'hrm.payroll.generate' => 'write',
                    'hrm.payroll.process' => 'approve',

                    // Payroll Period
                    'hrm.payroll_period.view' => 'read',
                    'hrm.payroll_period.manage' => 'write',

                    // Salary Components
                    'hrm.salary_components.view' => 'read',
                    'hrm.salary_components.manage' => 'write',

                    // Employee Loans
                    'hrm.employee_loans.view' => 'read',
                    'hrm.employee_loans.create' => 'write',
                    'hrm.employee_loans.approve' => 'approve',

                    // Employee Commissions
                    'hrm.employee_commissions.view' => 'read',
                    'hrm.employee_commissions.manage' => 'write',

                    // Advance Salary
                    'hrm.advance_salary.view' => 'read',
                    'hrm.advance_salary.create' => 'write',
                    'hrm.advance_salary.approve' => 'approve',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.hrm_reports.view' => 'read',
                    'reports.exports.create' => 'write',
                ],
            ],

            // ==========================================
            // PROJECT MANAGER POLICY
            // ==========================================
            [
                'name' => 'Project Manager',
                'slug' => 'project-manager',
                'description' => 'Project management access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 55,
                'icon' => 'project-diagram',
                'color' => 'violet',
                'permissions' => [
                    // Projects
                    'project.projects.view' => 'read',
                    'project.projects.create' => 'write',
                    'project.projects.update' => 'write',
                    'project.projects.delete' => 'delete',

                    // Project Types
                    'project.project_types.view' => 'read',
                    'project.project_types.manage' => 'write',

                    // Clients
                    'project.clients.view' => 'read',
                    'project.clients.manage' => 'write',

                    // Bill of Quantities
                    'project.bill_of_quantities.view' => 'read',
                    'project.bill_of_quantities.manage' => 'write',

                    // Consultants
                    'project.consultants.view' => 'read',
                    'project.consultants.manage' => 'write',

                    // Reports
                    'reports.dashboard.view' => 'read',
                ],
            ],

            // ==========================================
            // ASSET MANAGER POLICY
            // ==========================================
            [
                'name' => 'Asset Manager',
                'slug' => 'asset-manager',
                'description' => 'Asset and vehicle management access',
                'is_system' => true,
                'is_default' => false,
                'priority' => 45,
                'icon' => 'boxes',
                'color' => 'gray',
                'permissions' => [
                    // Assets
                    'asset.assets.view' => 'read',
                    'asset.assets.create' => 'write',
                    'asset.assets.update' => 'write',
                    'asset.assets.delete' => 'delete',

                    // Vehicles
                    'asset.vehicles.view' => 'read',
                    'asset.vehicles.manage' => 'write',

                    // Reports
                    'reports.dashboard.view' => 'read',
                ],
            ],

            // ==========================================
            // ADMINISTRATOR POLICY
            // ==========================================
            [
                'name' => 'Administrator',
                'slug' => 'administrator',
                'description' => 'System administration access - users, policies, settings',
                'is_system' => true,
                'is_default' => false,
                'priority' => 90,
                'icon' => 'user-shield',
                'color' => 'red',
                'permissions' => [
                    // User Management
                    'admin.users.view' => 'read',
                    'admin.users.create' => 'write',
                    'admin.users.update' => 'write',
                    'admin.users.delete' => 'delete',

                    // Policy Management
                    'admin.policies.view' => 'read',
                    'admin.policies.create' => 'write',
                    'admin.policies.update' => 'write',
                    'admin.policies.delete' => 'delete',
                    'admin.policies.assign' => 'approve',
                    'admin.policies.revoke' => 'approve',

                    // Permission Management
                    'admin.permissions.view' => 'read',
                    'admin.permissions.manage' => 'write',

                    // Login Activity
                    'admin.login_activity.view' => 'read',

                    // Settings
                    'settings.company.view' => 'read',
                    'settings.company.update' => 'write',
                    'settings.branches.view' => 'read',
                    'settings.branches.manage' => 'write',
                    'settings.general.view' => 'read',
                    'settings.general.update' => 'write',
                    'settings.system_configuration.view' => 'read',
                    'settings.system_configuration.manage' => 'write',
                    'settings.configuration_profiles.view' => 'read',
                    'settings.configuration_profiles.create' => 'write',
                    'settings.configuration_profiles.update' => 'write',
                    'settings.configuration_profiles.delete' => 'delete',
                    'settings.configuration_profiles.assign' => 'write',

                    // Documents
                    'documents.attachments.view' => 'read',
                    'documents.attachments.upload' => 'write',
                    'documents.attachments.delete' => 'delete',

                    // Reports
                    'reports.dashboard.view' => 'read',
                    'reports.exports.create' => 'write',
                ],
            ],

            // ==========================================
            // EMPLOYEE (DEFAULT) POLICY
            // ==========================================
            [
                'name' => 'Employee',
                'slug' => 'employee',
                'description' => 'Basic employee access for self-service',
                'is_system' => true,
                'is_default' => true,
                'priority' => 10,
                'icon' => 'user',
                'color' => 'gray',
                'permissions' => [
                    // Self-service attendance
                    'hrm.attendance.view' => 'read',
                    'hrm.attendance.mark' => 'write',

                    // Leave
                    'hrm.leave.view' => 'read',
                    'hrm.leave.apply' => 'write',

                    // View own payroll
                    'hrm.payroll.view' => 'read',

                    // Dashboard
                    'reports.dashboard.view' => 'read',

                    // Documents (own)
                    'documents.attachments.view' => 'read',
                    'documents.attachments.upload' => 'write',
                ],
            ],

            // ==========================================
            // VIEWER POLICY
            // ==========================================
            [
                'name' => 'Viewer',
                'slug' => 'viewer',
                'description' => 'Read-only access to view data',
                'is_system' => true,
                'is_default' => false,
                'priority' => 5,
                'icon' => 'eye',
                'color' => 'gray',
                'permissions' => [
                    'hrm.employees.view' => 'read',
                    'hrm.attendance.view' => 'read',
                    'inventory.raw_products.view' => 'read',
                    'inventory.stock.view' => 'read',
                    'sales.customers.view' => 'read',
                    'sales.sale_orders.view' => 'read',
                    'sales.sale_invoices.view' => 'read',
                    'purchase.vendors.view' => 'read',
                    'purchase.purchase_orders.view' => 'read',
                    'manufacturing.productions.view' => 'read',
                    'manufacturing.formulations.view' => 'read',
                    'reports.dashboard.view' => 'read',
                ],
            ],
        ];
    }

    /**
     * Get all permissions with a specific level.
     */
    private function getAllPermissions(string $level): array
    {
        $permissions = Permission::all();
        $result = [];

        foreach ($permissions as $permission) {
            $result[$permission->name] = $level;
        }

        return $result;
    }
}
