<?php

namespace Database\Seeders;

use App\Models\Admin\Permission;
use App\Models\Admin\Policy;
use App\Models\Admin\UserPolicyAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ComprehensivePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Starting Permission Seeder...');

        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        $permissions = $this->getPermissions();
        $this->command->info('Found ' . count($permissions) . ' permissions to seed.');

        // Insert permissions using upsert for idempotency (prevents duplicates)
        Permission::query()->upsert(
            $permissions,
            ['name'], // unique key - if name exists, update; otherwise insert
            array_keys($permissions[0]) // fields to update on duplicate
        );

        $this->command->info('✓ Successfully seeded ' . count($permissions) . ' permissions.');

        // Create CEO Full Access policy with all permissions and assign to anwar@gmail.com
        $this->createCEOFullAccessPolicy();

        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $this->command->info('✓ Permission seeding completed successfully!');
    }

    /**
     * Get all permissions extracted from the frontend config.
     */
    private function getPermissions(): array
    {
        return [
            // Overview Module
            ['name' => 'overview.dashboard.view', 'module' => 'overview', 'entity' => 'dashboard', 'functionality' => 'view', 'display_name' => 'View Dashboard', 'description' => 'View the main dashboard and overview', 'risk_level' => 'low', 'is_active' => true],

            // Overview Module - Reports
            ['name' => 'overview.general_reports.view', 'module' => 'overview', 'entity' => 'general_reports', 'functionality' => 'view', 'display_name' => 'View General Reports', 'description' => 'View general reports (journal, ledger, trial balance, etc.)', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'overview.purchase_reports.view', 'module' => 'overview', 'entity' => 'purchase_reports', 'functionality' => 'view', 'display_name' => 'View Purchase Reports', 'description' => 'View purchase reports by employee, vendor, period, etc.', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'overview.supplier_reports.view', 'module' => 'overview', 'entity' => 'supplier_reports', 'functionality' => 'view', 'display_name' => 'View Supplier Reports', 'description' => 'View supplier reports (payable, statements, ledgers, etc.)', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'overview.customer_reports.view', 'module' => 'overview', 'entity' => 'customer_reports', 'functionality' => 'view', 'display_name' => 'View Customer Reports', 'description' => 'View customer reports (receivable, statements, ledgers, etc.)', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'overview.profit_loss_reports.view', 'module' => 'overview', 'entity' => 'profit_loss_reports', 'functionality' => 'view', 'display_name' => 'View Profit & Loss Reports', 'description' => 'View profit & loss reports by period and cost center', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Accounts
            ['name' => 'finance.accounts.view', 'module' => 'finance', 'entity' => 'accounts', 'functionality' => 'view', 'display_name' => 'View Accounts', 'description' => 'View financial accounts', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.transactions.view', 'module' => 'finance', 'entity' => 'transactions', 'functionality' => 'view', 'display_name' => 'View Transactions', 'description' => 'View financial transactions', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.payment_vouchers.view', 'module' => 'finance', 'entity' => 'payment_vouchers', 'functionality' => 'view', 'display_name' => 'View Payment Vouchers', 'description' => 'View payment vouchers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.receipt_vouchers.view', 'module' => 'finance', 'entity' => 'receipt_vouchers', 'functionality' => 'view', 'display_name' => 'View Receipt Vouchers', 'description' => 'View receipt vouchers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.internal_transfers.view', 'module' => 'finance', 'entity' => 'internal_transfers', 'functionality' => 'view', 'display_name' => 'View Internal Transfers', 'description' => 'View internal fund transfers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.expenses.view', 'module' => 'finance', 'entity' => 'expenses', 'functionality' => 'view', 'display_name' => 'View Expenses', 'description' => 'View expenses', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.bank_accounts.manage', 'module' => 'finance', 'entity' => 'bank_accounts', 'functionality' => 'manage', 'display_name' => 'Manage Bank Accounts', 'description' => 'Manage bank accounts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.bank_accounts.view', 'module' => 'finance', 'entity' => 'bank_accounts', 'functionality' => 'view', 'display_name' => 'View Bank Accounts', 'description' => 'View bank accounts', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Loans & Advances
            ['name' => 'finance.loans.view', 'module' => 'finance', 'entity' => 'loans', 'functionality' => 'view', 'display_name' => 'View Loans', 'description' => 'View loans', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.advance_payments.view', 'module' => 'finance', 'entity' => 'advance_payments', 'functionality' => 'view', 'display_name' => 'View Advance Payments', 'description' => 'View advance payments', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.loan_interest.view', 'module' => 'finance', 'entity' => 'loan_interest', 'functionality' => 'view', 'display_name' => 'View Loan Interest', 'description' => 'View loan interest', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.loan_repayments.view', 'module' => 'finance', 'entity' => 'loan_repayments', 'functionality' => 'view', 'display_name' => 'View Loan Repayments', 'description' => 'View loan repayments', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Budgeting & Planning
            ['name' => 'finance.budgets.create', 'module' => 'finance', 'entity' => 'budgets', 'functionality' => 'create', 'display_name' => 'Create Budgets', 'description' => 'Create financial budgets', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.budget_analysis.view', 'module' => 'finance', 'entity' => 'budget_analysis', 'functionality' => 'view', 'display_name' => 'View Budget Analysis', 'description' => 'View budget analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.budget_variance.view', 'module' => 'finance', 'entity' => 'budget_variance', 'functionality' => 'view', 'display_name' => 'View Budget Variance', 'description' => 'View budget variance reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.financial_forecasts.view', 'module' => 'finance', 'entity' => 'financial_forecasts', 'functionality' => 'view', 'display_name' => 'View Financial Forecasts', 'description' => 'View financial forecasts', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Cost Management
            ['name' => 'finance.cost_centers.view', 'module' => 'finance', 'entity' => 'cost_centers', 'functionality' => 'view', 'display_name' => 'View Cost Centers', 'description' => 'View cost centers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.product_costing.view', 'module' => 'finance', 'entity' => 'product_costing', 'functionality' => 'view', 'display_name' => 'View Product Costing', 'description' => 'View product costing', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.overhead_allocation.view', 'module' => 'finance', 'entity' => 'overhead_allocation', 'functionality' => 'view', 'display_name' => 'View Overhead Allocation', 'description' => 'View overhead allocation', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.profitability_analysis.view', 'module' => 'finance', 'entity' => 'profitability_analysis', 'functionality' => 'view', 'display_name' => 'View Profitability Analysis', 'description' => 'View profitability analysis', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Tax & Compliance
            ['name' => 'finance.tax_returns.view', 'module' => 'finance', 'entity' => 'tax_returns', 'functionality' => 'view', 'display_name' => 'View Tax Returns', 'description' => 'View tax returns', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.vat_gst.manage', 'module' => 'finance', 'entity' => 'vat_gst', 'functionality' => 'manage', 'display_name' => 'Manage VAT/GST', 'description' => 'Manage VAT and GST', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.withholding_tax.manage', 'module' => 'finance', 'entity' => 'withholding_tax', 'functionality' => 'manage', 'display_name' => 'Manage Withholding Tax', 'description' => 'Manage withholding tax', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.audit_trail.view', 'module' => 'finance', 'entity' => 'audit_trail', 'functionality' => 'view', 'display_name' => 'View Audit Trail', 'description' => 'View finance audit trail', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Reports & Analytics
            ['name' => 'finance.reports.view', 'module' => 'finance', 'entity' => 'reports', 'functionality' => 'view', 'display_name' => 'View Finance Reports', 'description' => 'View financial reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.dashboard.view', 'module' => 'finance', 'entity' => 'dashboard', 'functionality' => 'view', 'display_name' => 'View Finance Dashboard', 'description' => 'View finance dashboard', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.kpi_monitoring.view', 'module' => 'finance', 'entity' => 'kpi_monitoring', 'functionality' => 'view', 'display_name' => 'View KPI Monitoring', 'description' => 'View KPI monitoring', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.trend_analysis.view', 'module' => 'finance', 'entity' => 'trend_analysis', 'functionality' => 'view', 'display_name' => 'View Trend Analysis', 'description' => 'View financial trend analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.financial_ratios.view', 'module' => 'finance', 'entity' => 'financial_ratios', 'functionality' => 'view', 'display_name' => 'View Financial Ratios', 'description' => 'View financial ratios', 'risk_level' => 'low', 'is_active' => true],

            // Finance Module - Settings
            ['name' => 'finance.settings.view', 'module' => 'finance', 'entity' => 'settings', 'functionality' => 'view', 'display_name' => 'View Finance Settings', 'description' => 'View finance settings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.settings.manage', 'module' => 'finance', 'entity' => 'settings', 'functionality' => 'manage', 'display_name' => 'Manage Finance Settings', 'description' => 'Manage finance settings', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.tax_categories.manage', 'module' => 'finance', 'entity' => 'tax_categories', 'functionality' => 'manage', 'display_name' => 'Manage Tax Categories', 'description' => 'Manage tax categories', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'finance.payment_methods.view', 'module' => 'finance', 'entity' => 'payment_methods', 'functionality' => 'view', 'display_name' => 'View Payment Methods', 'description' => 'View payment methods', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'finance.currencies.view', 'module' => 'finance', 'entity' => 'currencies', 'functionality' => 'view', 'display_name' => 'View Currencies', 'description' => 'View currencies', 'risk_level' => 'low', 'is_active' => true],

            // Manufacturing Module - Planning
            ['name' => 'manufacturing.master_schedule.view', 'module' => 'manufacturing', 'entity' => 'master_schedule', 'functionality' => 'view', 'display_name' => 'View Master Schedule', 'description' => 'View production master schedule', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.capacity_planning.view', 'module' => 'manufacturing', 'entity' => 'capacity_planning', 'functionality' => 'view', 'display_name' => 'View Capacity Planning', 'description' => 'View capacity planning', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.demand_forecasting.view', 'module' => 'manufacturing', 'entity' => 'demand_forecasting', 'functionality' => 'view', 'display_name' => 'View Demand Forecasting', 'description' => 'View demand forecasting', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.resource_allocation.view', 'module' => 'manufacturing', 'entity' => 'resource_allocation', 'functionality' => 'view', 'display_name' => 'View Resource Allocation', 'description' => 'View resource allocation', 'risk_level' => 'low', 'is_active' => true],

            // Manufacturing Module - Production Orders
            ['name' => 'manufacturing.production_orders.view', 'module' => 'manufacturing', 'entity' => 'production_orders', 'functionality' => 'view', 'display_name' => 'View Production Orders', 'description' => 'View production orders', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.production_orders.create', 'module' => 'manufacturing', 'entity' => 'production_orders', 'functionality' => 'create', 'display_name' => 'Create Production Orders', 'description' => 'Create production orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.production_orders.update', 'module' => 'manufacturing', 'entity' => 'production_orders', 'functionality' => 'update', 'display_name' => 'Update Production Orders', 'description' => 'Update production orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.production_orders.delete', 'module' => 'manufacturing', 'entity' => 'production_orders', 'functionality' => 'delete', 'display_name' => 'Delete Production Orders', 'description' => 'Delete production orders', 'risk_level' => 'high', 'is_active' => true],

            // Manufacturing Module - Formulas
            ['name' => 'manufacturing.formulas.view', 'module' => 'manufacturing', 'entity' => 'formulas', 'functionality' => 'view', 'display_name' => 'View Formulas', 'description' => 'View production formulas', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.formulas.create', 'module' => 'manufacturing', 'entity' => 'formulas', 'functionality' => 'create', 'display_name' => 'Create Formulas', 'description' => 'Create production formulas', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.formulas.update', 'module' => 'manufacturing', 'entity' => 'formulas', 'functionality' => 'update', 'display_name' => 'Update Formulas', 'description' => 'Update production formulas', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.formulas.delete', 'module' => 'manufacturing', 'entity' => 'formulas', 'functionality' => 'delete', 'display_name' => 'Delete Formulas', 'description' => 'Delete production formulas', 'risk_level' => 'high', 'is_active' => true],

            // Manufacturing Module - Operations
            ['name' => 'manufacturing.work_orders.view', 'module' => 'manufacturing', 'entity' => 'work_orders', 'functionality' => 'view', 'display_name' => 'View Work Orders', 'description' => 'View work orders', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.machine_status.view', 'module' => 'manufacturing', 'entity' => 'machine_status', 'functionality' => 'view', 'display_name' => 'View Machine Status', 'description' => 'View machine status', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.operator_dashboard.view', 'module' => 'manufacturing', 'entity' => 'operator_dashboard', 'functionality' => 'view', 'display_name' => 'View Operator Dashboard', 'description' => 'View operator dashboard', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.real_time_monitoring.view', 'module' => 'manufacturing', 'entity' => 'real_time_monitoring', 'functionality' => 'view', 'display_name' => 'View Real-time Monitoring', 'description' => 'View real-time monitoring', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.downtime_tracking.manage', 'module' => 'manufacturing', 'entity' => 'downtime_tracking', 'functionality' => 'manage', 'display_name' => 'Manage Downtime Tracking', 'description' => 'Manage downtime tracking', 'risk_level' => 'medium', 'is_active' => true],

            // Manufacturing Module - Quality Control
            ['name' => 'manufacturing.inspection_plans.view', 'module' => 'manufacturing', 'entity' => 'inspection_plans', 'functionality' => 'view', 'display_name' => 'View Inspection Plans', 'description' => 'View inspection plans', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.batch_testing.view', 'module' => 'manufacturing', 'entity' => 'batch_testing', 'functionality' => 'view', 'display_name' => 'View Batch Testing', 'description' => 'View batch testing', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.quality_certificates.view', 'module' => 'manufacturing', 'entity' => 'quality_certificates', 'functionality' => 'view', 'display_name' => 'View Quality Certificates', 'description' => 'View quality certificates', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.non_conformance_reports.manage', 'module' => 'manufacturing', 'entity' => 'non_conformance_reports', 'functionality' => 'manage', 'display_name' => 'Manage Non-Conformance Reports', 'description' => 'Manage non-conformance reports', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.corrective_actions.manage', 'module' => 'manufacturing', 'entity' => 'corrective_actions', 'functionality' => 'manage', 'display_name' => 'Manage Corrective Actions', 'description' => 'Manage corrective actions', 'risk_level' => 'medium', 'is_active' => true],

            // Manufacturing Module - Maintenance
            ['name' => 'manufacturing.preventive_maintenance.view', 'module' => 'manufacturing', 'entity' => 'preventive_maintenance', 'functionality' => 'view', 'display_name' => 'View Preventive Maintenance', 'description' => 'View preventive maintenance', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.maintenance_work_orders.manage', 'module' => 'manufacturing', 'entity' => 'maintenance_work_orders', 'functionality' => 'manage', 'display_name' => 'Manage Maintenance Work Orders', 'description' => 'Manage maintenance work orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.equipment_history.view', 'module' => 'manufacturing', 'entity' => 'equipment_history', 'functionality' => 'view', 'display_name' => 'View Equipment History', 'description' => 'View equipment history', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.spare_parts.manage', 'module' => 'manufacturing', 'entity' => 'spare_parts', 'functionality' => 'manage', 'display_name' => 'Manage Spare Parts', 'description' => 'Manage spare parts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.downtime_analysis.view', 'module' => 'manufacturing', 'entity' => 'downtime_analysis', 'functionality' => 'view', 'display_name' => 'View Downtime Analysis', 'description' => 'View downtime analysis', 'risk_level' => 'low', 'is_active' => true],

            // Manufacturing Module - Costing
            ['name' => 'manufacturing.standard_costs.view', 'module' => 'manufacturing', 'entity' => 'standard_costs', 'functionality' => 'view', 'display_name' => 'View Standard Costs', 'description' => 'View standard costs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.actual_costs.view', 'module' => 'manufacturing', 'entity' => 'actual_costs', 'functionality' => 'view', 'display_name' => 'View Actual Costs', 'description' => 'View actual costs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.cost_variance.view', 'module' => 'manufacturing', 'entity' => 'cost_variance', 'functionality' => 'view', 'display_name' => 'View Cost Variance', 'description' => 'View cost variance', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.cost_overhead_allocation.manage', 'module' => 'manufacturing', 'entity' => 'cost_overhead_allocation', 'functionality' => 'manage', 'display_name' => 'Manage Cost Overhead Allocation', 'description' => 'Manage cost overhead allocation', 'risk_level' => 'medium', 'is_active' => true],

            // Manufacturing Module - Reports
            ['name' => 'manufacturing.production_summary.view', 'module' => 'manufacturing', 'entity' => 'production_summary', 'functionality' => 'view', 'display_name' => 'View Production Summary', 'description' => 'View production summary', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.efficiency_reports.view', 'module' => 'manufacturing', 'entity' => 'efficiency_reports', 'functionality' => 'view', 'display_name' => 'View Efficiency Reports', 'description' => 'View efficiency reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.waste_analysis.view', 'module' => 'manufacturing', 'entity' => 'waste_analysis', 'functionality' => 'view', 'display_name' => 'View Waste Analysis', 'description' => 'View waste analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'manufacturing.batch_traceability.view', 'module' => 'manufacturing', 'entity' => 'batch_traceability', 'functionality' => 'view', 'display_name' => 'View Batch Traceability', 'description' => 'View batch traceability', 'risk_level' => 'low', 'is_active' => true],

            // Manufacturing Module - Settings
            ['name' => 'manufacturing.production_pipelines.manage', 'module' => 'manufacturing', 'entity' => 'production_pipelines', 'functionality' => 'manage', 'display_name' => 'Manage Production Pipelines', 'description' => 'Manage production pipelines', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.work_centers.manage', 'module' => 'manufacturing', 'entity' => 'work_centers', 'functionality' => 'manage', 'display_name' => 'Manage Work Centers', 'description' => 'Manage work centers', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.production_routing.manage', 'module' => 'manufacturing', 'entity' => 'production_routing', 'functionality' => 'manage', 'display_name' => 'Manage Production Routing', 'description' => 'Manage production routing', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.manufacturing_operations.manage', 'module' => 'manufacturing', 'entity' => 'manufacturing_operations', 'functionality' => 'manage', 'display_name' => 'Manage Manufacturing Operations', 'description' => 'Manage manufacturing operations', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'manufacturing.system_parameters.manage', 'module' => 'manufacturing', 'entity' => 'system_parameters', 'functionality' => 'manage', 'display_name' => 'Manage System Parameters', 'description' => 'Manage system parameters', 'risk_level' => 'medium', 'is_active' => true],

            // Sales Module - Lead Management
            ['name' => 'sales.reports.view', 'module' => 'sales', 'entity' => 'reports', 'functionality' => 'view', 'display_name' => 'View Sales Reports', 'description' => 'View sales reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.leads.view', 'module' => 'sales', 'entity' => 'leads', 'functionality' => 'view', 'display_name' => 'View Leads', 'description' => 'View sales leads', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.leads.create', 'module' => 'sales', 'entity' => 'leads', 'functionality' => 'create', 'display_name' => 'Create Leads', 'description' => 'Create sales leads', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.leads.update', 'module' => 'sales', 'entity' => 'leads', 'functionality' => 'update', 'display_name' => 'Update Leads', 'description' => 'Update sales leads', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.leads.delete', 'module' => 'sales', 'entity' => 'leads', 'functionality' => 'delete', 'display_name' => 'Delete Leads', 'description' => 'Delete sales leads', 'risk_level' => 'high', 'is_active' => true],

            // Sales Module - Opportunities
            ['name' => 'sales.opportunities.view', 'module' => 'sales', 'entity' => 'opportunities', 'functionality' => 'view', 'display_name' => 'View Opportunities', 'description' => 'View sales opportunities', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.opportunities.create', 'module' => 'sales', 'entity' => 'opportunities', 'functionality' => 'create', 'display_name' => 'Create Opportunities', 'description' => 'Create sales opportunities', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.opportunities.update', 'module' => 'sales', 'entity' => 'opportunities', 'functionality' => 'update', 'display_name' => 'Update Opportunities', 'description' => 'Update sales opportunities', 'risk_level' => 'medium', 'is_active' => true],

            // Sales Module - Quotations
            ['name' => 'sales.quotations.view', 'module' => 'sales', 'entity' => 'quotations', 'functionality' => 'view', 'display_name' => 'View Quotations', 'description' => 'View sales quotations', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.quotations.create', 'module' => 'sales', 'entity' => 'quotations', 'functionality' => 'create', 'display_name' => 'Create Quotations', 'description' => 'Create sales quotations', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.quotations.update', 'module' => 'sales', 'entity' => 'quotations', 'functionality' => 'update', 'display_name' => 'Update Quotations', 'description' => 'Update sales quotations', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.quotations.delete', 'module' => 'sales', 'entity' => 'quotations', 'functionality' => 'delete', 'display_name' => 'Delete Quotations', 'description' => 'Delete sales quotations', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'sales.quotations.approve', 'module' => 'sales', 'entity' => 'quotations', 'functionality' => 'approve', 'display_name' => 'Approve Quotations', 'description' => 'Approve sales quotations', 'risk_level' => 'high', 'is_active' => true],

            // Sales Module - Orders
            ['name' => 'sales.orders.view', 'module' => 'sales', 'entity' => 'orders', 'functionality' => 'view', 'display_name' => 'View Orders', 'description' => 'View sales orders', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.orders.create', 'module' => 'sales', 'entity' => 'orders', 'functionality' => 'create', 'display_name' => 'Create Orders', 'description' => 'Create sales orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.orders.update', 'module' => 'sales', 'entity' => 'orders', 'functionality' => 'update', 'display_name' => 'Update Orders', 'description' => 'Update sales orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.orders.delete', 'module' => 'sales', 'entity' => 'orders', 'functionality' => 'delete', 'display_name' => 'Delete Orders', 'description' => 'Delete sales orders', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'sales.orders.approve', 'module' => 'sales', 'entity' => 'orders', 'functionality' => 'approve', 'display_name' => 'Approve Orders', 'description' => 'Approve sales orders', 'risk_level' => 'high', 'is_active' => true],

            // Sales Module - Delivery Notes
            ['name' => 'sales.delivery_notes.view', 'module' => 'sales', 'entity' => 'delivery_notes', 'functionality' => 'view', 'display_name' => 'View Delivery Notes', 'description' => 'View delivery notes', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.delivery_notes.create', 'module' => 'sales', 'entity' => 'delivery_notes', 'functionality' => 'create', 'display_name' => 'Create Delivery Notes', 'description' => 'Create delivery notes', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.delivery_notes.update', 'module' => 'sales', 'entity' => 'delivery_notes', 'functionality' => 'update', 'display_name' => 'Update Delivery Notes', 'description' => 'Update delivery notes', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.delivery_notes.delete', 'module' => 'sales', 'entity' => 'delivery_notes', 'functionality' => 'delete', 'display_name' => 'Delete Delivery Notes', 'description' => 'Delete delivery notes', 'risk_level' => 'high', 'is_active' => true],

            // Sales Module - Sales Returns
            ['name' => 'sales.sales_returns.view', 'module' => 'sales', 'entity' => 'sales_returns', 'functionality' => 'view', 'display_name' => 'View Sales Returns', 'description' => 'View sales returns', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.sales_returns.create', 'module' => 'sales', 'entity' => 'sales_returns', 'functionality' => 'create', 'display_name' => 'Create Sales Returns', 'description' => 'Create sales returns', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.sales_returns.update', 'module' => 'sales', 'entity' => 'sales_returns', 'functionality' => 'update', 'display_name' => 'Update Sales Returns', 'description' => 'Update sales returns', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.sales_returns.delete', 'module' => 'sales', 'entity' => 'sales_returns', 'functionality' => 'delete', 'display_name' => 'Delete Sales Returns', 'description' => 'Delete sales returns', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'sales.sales_returns.approve', 'module' => 'sales', 'entity' => 'sales_returns', 'functionality' => 'approve', 'display_name' => 'Approve Sales Returns', 'description' => 'Approve sales returns', 'risk_level' => 'high', 'is_active' => true],

            // Sales Module - Dispatch Management
            ['name' => 'sales.dispatch_orders.view', 'module' => 'sales', 'entity' => 'dispatch_orders', 'functionality' => 'view', 'display_name' => 'View Dispatch Orders', 'description' => 'View dispatch orders', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.packing_lists.view', 'module' => 'sales', 'entity' => 'packing_lists', 'functionality' => 'view', 'display_name' => 'View Packing Lists', 'description' => 'View packing lists', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.loading_sheets.view', 'module' => 'sales', 'entity' => 'loading_sheets', 'functionality' => 'view', 'display_name' => 'View Loading Sheets', 'description' => 'View loading sheets', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.transport_management.view', 'module' => 'sales', 'entity' => 'transport_management', 'functionality' => 'view', 'display_name' => 'View Transport Management', 'description' => 'View transport management', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.route_planning.view', 'module' => 'sales', 'entity' => 'route_planning', 'functionality' => 'view', 'display_name' => 'View Route Planning', 'description' => 'View route planning', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Invoices
            ['name' => 'sales.invoices.view', 'module' => 'sales', 'entity' => 'invoices', 'functionality' => 'view', 'display_name' => 'View Invoices', 'description' => 'View sales invoices', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.invoices.create', 'module' => 'sales', 'entity' => 'invoices', 'functionality' => 'create', 'display_name' => 'Create Invoices', 'description' => 'Create sales invoices', 'risk_level' => 'medium', 'is_active' => true],

            // Sales Module - Credit Notes
            ['name' => 'sales.credit_notes.view', 'module' => 'sales', 'entity' => 'credit_notes', 'functionality' => 'view', 'display_name' => 'View Credit Notes', 'description' => 'View sales credit notes', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Payments
            ['name' => 'sales.payments.view', 'module' => 'sales', 'entity' => 'payments', 'functionality' => 'view', 'display_name' => 'View Payments', 'description' => 'View sales payments', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.payments.create', 'module' => 'sales', 'entity' => 'payments', 'functionality' => 'create', 'display_name' => 'Create Payments', 'description' => 'Create sales payments', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.payment_methods.manage', 'module' => 'sales', 'entity' => 'payment_methods', 'functionality' => 'manage', 'display_name' => 'Manage Payment Methods', 'description' => 'Manage payment methods', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.payment_reconciliation.manage', 'module' => 'sales', 'entity' => 'payment_reconciliation', 'functionality' => 'manage', 'display_name' => 'Manage Payment Reconciliation', 'description' => 'Manage payment reconciliation', 'risk_level' => 'medium', 'is_active' => true],

            // Sales Module - Customers
            ['name' => 'sales.customers.view', 'module' => 'sales', 'entity' => 'customers', 'functionality' => 'view', 'display_name' => 'View Customers', 'description' => 'View customers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.customers.create', 'module' => 'sales', 'entity' => 'customers', 'functionality' => 'create', 'display_name' => 'Create Customers', 'description' => 'Create customers', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'sales.customer_credit.manage', 'module' => 'sales', 'entity' => 'customer_credit', 'functionality' => 'manage', 'display_name' => 'Manage Customer Credit', 'description' => 'Manage customer credit', 'risk_level' => 'medium', 'is_active' => true],

            // Sales Module - Activity Management
            ['name' => 'sales.calendar.view', 'module' => 'sales', 'entity' => 'calendar', 'functionality' => 'view', 'display_name' => 'View Calendar', 'description' => 'View sales calendar', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.tasks.view', 'module' => 'sales', 'entity' => 'tasks', 'functionality' => 'view', 'display_name' => 'View Tasks', 'description' => 'View sales tasks', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.meetings.view', 'module' => 'sales', 'entity' => 'meetings', 'functionality' => 'view', 'display_name' => 'View Meetings', 'description' => 'View sales meetings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.call_logs.view', 'module' => 'sales', 'entity' => 'call_logs', 'functionality' => 'view', 'display_name' => 'View Call Logs', 'description' => 'View call logs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.email_communications.view', 'module' => 'sales', 'entity' => 'email_communications', 'functionality' => 'view', 'display_name' => 'View Email Communications', 'description' => 'View email communications', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Marketing
            ['name' => 'sales.campaigns.view', 'module' => 'sales', 'entity' => 'campaigns', 'functionality' => 'view', 'display_name' => 'View Campaigns', 'description' => 'View marketing campaigns', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.email_templates.view', 'module' => 'sales', 'entity' => 'email_templates', 'functionality' => 'view', 'display_name' => 'View Email Templates', 'description' => 'View email templates', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.lead_sources.view', 'module' => 'sales', 'entity' => 'lead_sources', 'functionality' => 'view', 'display_name' => 'View Lead Sources', 'description' => 'View lead sources', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.newsletters.view', 'module' => 'sales', 'entity' => 'newsletters', 'functionality' => 'view', 'display_name' => 'View Newsletters', 'description' => 'View newsletters', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Product Management
            ['name' => 'sales.products.view', 'module' => 'sales', 'entity' => 'products', 'functionality' => 'view', 'display_name' => 'View Products', 'description' => 'View products', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.color_variants.view', 'module' => 'sales', 'entity' => 'color_variants', 'functionality' => 'view', 'display_name' => 'View Color Variants', 'description' => 'View color variants', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.price_lists.view', 'module' => 'sales', 'entity' => 'price_lists', 'functionality' => 'view', 'display_name' => 'View Price Lists', 'description' => 'View price lists', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.promotions.view', 'module' => 'sales', 'entity' => 'promotions', 'functionality' => 'view', 'display_name' => 'View Promotions', 'description' => 'View promotions', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Customer Service
            ['name' => 'sales.support_tickets.view', 'module' => 'sales', 'entity' => 'support_tickets', 'functionality' => 'view', 'display_name' => 'View Support Tickets', 'description' => 'View support tickets', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.complaints.view', 'module' => 'sales', 'entity' => 'complaints', 'functionality' => 'view', 'display_name' => 'View Complaints', 'description' => 'View customer complaints', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.warranty_claims.view', 'module' => 'sales', 'entity' => 'warranty_claims', 'functionality' => 'view', 'display_name' => 'View Warranty Claims', 'description' => 'View warranty claims', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.customer_feedback.view', 'module' => 'sales', 'entity' => 'customer_feedback', 'functionality' => 'view', 'display_name' => 'View Customer Feedback', 'description' => 'View customer feedback', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Analytics
            ['name' => 'sales.dashboard.view', 'module' => 'sales', 'entity' => 'dashboard', 'functionality' => 'view', 'display_name' => 'View Sales Dashboard', 'description' => 'View sales dashboard', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.conversion_funnel.view', 'module' => 'sales', 'entity' => 'conversion_funnel', 'functionality' => 'view', 'display_name' => 'View Conversion Funnel', 'description' => 'View conversion funnel', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.customer_lifetime_value.view', 'module' => 'sales', 'entity' => 'customer_lifetime_value', 'functionality' => 'view', 'display_name' => 'View Customer Lifetime Value', 'description' => 'View customer lifetime value', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'sales.sales_forecasting.view', 'module' => 'sales', 'entity' => 'sales_forecasting', 'functionality' => 'view', 'display_name' => 'View Sales Forecasting', 'description' => 'View sales forecasting', 'risk_level' => 'low', 'is_active' => true],

            // Sales Module - Settings
            ['name' => 'sales.settings.manage', 'module' => 'sales', 'entity' => 'settings', 'functionality' => 'manage', 'display_name' => 'Manage Sales Settings', 'description' => 'Manage sales settings', 'risk_level' => 'medium', 'is_active' => true],

            // Procurement Module - Requisitions
            ['name' => 'procurement.requisitions.view', 'module' => 'procurement', 'entity' => 'requisitions', 'functionality' => 'view', 'display_name' => 'View Requisitions', 'description' => 'View purchase requisitions', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.requisitions.create', 'module' => 'procurement', 'entity' => 'requisitions', 'functionality' => 'create', 'display_name' => 'Create Requisitions', 'description' => 'Create purchase requisitions', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.requisitions.update', 'module' => 'procurement', 'entity' => 'requisitions', 'functionality' => 'update', 'display_name' => 'Update Requisitions', 'description' => 'Update purchase requisitions', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.requisitions.delete', 'module' => 'procurement', 'entity' => 'requisitions', 'functionality' => 'delete', 'display_name' => 'Delete Requisitions', 'description' => 'Delete purchase requisitions', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'procurement.requisitions.approve', 'module' => 'procurement', 'entity' => 'requisitions', 'functionality' => 'approve', 'display_name' => 'Approve Requisitions', 'description' => 'Approve purchase requisitions', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Purchase Orders
            ['name' => 'procurement.orders.view', 'module' => 'procurement', 'entity' => 'orders', 'functionality' => 'view', 'display_name' => 'View Purchase Orders', 'description' => 'View purchase orders', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.orders.create', 'module' => 'procurement', 'entity' => 'orders', 'functionality' => 'create', 'display_name' => 'Create Purchase Orders', 'description' => 'Create purchase orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.orders.update', 'module' => 'procurement', 'entity' => 'orders', 'functionality' => 'update', 'display_name' => 'Update Purchase Orders', 'description' => 'Update purchase orders', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.orders.delete', 'module' => 'procurement', 'entity' => 'orders', 'functionality' => 'delete', 'display_name' => 'Delete Purchase Orders', 'description' => 'Delete purchase orders', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'procurement.orders.approve', 'module' => 'procurement', 'entity' => 'orders', 'functionality' => 'approve', 'display_name' => 'Approve Purchase Orders', 'description' => 'Approve purchase orders', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Bills
            ['name' => 'procurement.bills.view', 'module' => 'procurement', 'entity' => 'bills', 'functionality' => 'view', 'display_name' => 'View Bills', 'description' => 'View procurement bills', 'risk_level' => 'low', 'is_active' => true],

            // Procurement Module - Debit Notes
            ['name' => 'procurement.debit_notes.view', 'module' => 'procurement', 'entity' => 'debit_notes', 'functionality' => 'view', 'display_name' => 'View Debit Notes', 'description' => 'View debit notes', 'risk_level' => 'low', 'is_active' => true],

            // Procurement Module - Goods Receipts
            ['name' => 'procurement.goods_receipts.view', 'module' => 'procurement', 'entity' => 'goods_receipts', 'functionality' => 'view', 'display_name' => 'View Goods Receipts', 'description' => 'View goods receipts', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.goods_receipts.create', 'module' => 'procurement', 'entity' => 'goods_receipts', 'functionality' => 'create', 'display_name' => 'Create Goods Receipts', 'description' => 'Create goods receipts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.goods_receipts.update', 'module' => 'procurement', 'entity' => 'goods_receipts', 'functionality' => 'update', 'display_name' => 'Update Goods Receipts', 'description' => 'Update goods receipts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.goods_receipts.delete', 'module' => 'procurement', 'entity' => 'goods_receipts', 'functionality' => 'delete', 'display_name' => 'Delete Goods Receipts', 'description' => 'Delete goods receipts', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Suppliers
            ['name' => 'procurement.suppliers.view', 'module' => 'procurement', 'entity' => 'suppliers', 'functionality' => 'view', 'display_name' => 'View Suppliers', 'description' => 'View suppliers', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.suppliers.create', 'module' => 'procurement', 'entity' => 'suppliers', 'functionality' => 'create', 'display_name' => 'Create Suppliers', 'description' => 'Create suppliers', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.suppliers.update', 'module' => 'procurement', 'entity' => 'suppliers', 'functionality' => 'update', 'display_name' => 'Update Suppliers', 'description' => 'Update suppliers', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.suppliers.delete', 'module' => 'procurement', 'entity' => 'suppliers', 'functionality' => 'delete', 'display_name' => 'Delete Suppliers', 'description' => 'Delete suppliers', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Quotations
            ['name' => 'procurement.quotations.view', 'module' => 'procurement', 'entity' => 'quotations', 'functionality' => 'view', 'display_name' => 'View Quotations', 'description' => 'View procurement quotations', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.quotations.create', 'module' => 'procurement', 'entity' => 'quotations', 'functionality' => 'create', 'display_name' => 'Create Quotations', 'description' => 'Create procurement quotations', 'risk_level' => 'medium', 'is_active' => true],

            // Procurement Module - Contracts
            ['name' => 'procurement.contracts.view', 'module' => 'procurement', 'entity' => 'contracts', 'functionality' => 'view', 'display_name' => 'View Contracts', 'description' => 'View procurement contracts', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.contracts.create', 'module' => 'procurement', 'entity' => 'contracts', 'functionality' => 'create', 'display_name' => 'Create Contracts', 'description' => 'Create procurement contracts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.contract_templates.manage', 'module' => 'procurement', 'entity' => 'contract_templates', 'functionality' => 'manage', 'display_name' => 'Manage Contract Templates', 'description' => 'Manage contract templates', 'risk_level' => 'medium', 'is_active' => true],

            // Procurement Module - Quality Control
            ['name' => 'procurement.quality_inspections.view', 'module' => 'procurement', 'entity' => 'quality_inspections', 'functionality' => 'view', 'display_name' => 'View Quality Inspections', 'description' => 'View quality inspections', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.quality_certificates.view', 'module' => 'procurement', 'entity' => 'quality_certificates', 'functionality' => 'view', 'display_name' => 'View Quality Certificates', 'description' => 'View quality certificates', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.rejected_items.view', 'module' => 'procurement', 'entity' => 'rejected_items', 'functionality' => 'view', 'display_name' => 'View Rejected Items', 'description' => 'View rejected items', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.testing_lab.view', 'module' => 'procurement', 'entity' => 'testing_lab', 'functionality' => 'view', 'display_name' => 'View Testing Lab', 'description' => 'View testing lab', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.compliance.view', 'module' => 'procurement', 'entity' => 'compliance', 'functionality' => 'view', 'display_name' => 'View Compliance', 'description' => 'View procurement compliance', 'risk_level' => 'low', 'is_active' => true],

            // Procurement Module - Returns
            ['name' => 'procurement.returns.view', 'module' => 'procurement', 'entity' => 'returns', 'functionality' => 'view', 'display_name' => 'View Returns', 'description' => 'View procurement returns', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.returns.create', 'module' => 'procurement', 'entity' => 'returns', 'functionality' => 'create', 'display_name' => 'Create Returns', 'description' => 'Create procurement returns', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.returns.update', 'module' => 'procurement', 'entity' => 'returns', 'functionality' => 'update', 'display_name' => 'Update Returns', 'description' => 'Update procurement returns', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.returns.delete', 'module' => 'procurement', 'entity' => 'returns', 'functionality' => 'delete', 'display_name' => 'Delete Returns', 'description' => 'Delete procurement returns', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Vendor Bills
            ['name' => 'procurement.bills.view', 'module' => 'procurement', 'entity' => 'bills', 'functionality' => 'view', 'display_name' => 'View Vendor Bills', 'description' => 'View vendor bills', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.bills.create', 'module' => 'procurement', 'entity' => 'bills', 'functionality' => 'create', 'display_name' => 'Create Vendor Bills', 'description' => 'Create vendor bills', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.bills.update', 'module' => 'procurement', 'entity' => 'bills', 'functionality' => 'update', 'display_name' => 'Update Vendor Bills', 'description' => 'Update vendor bills', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.bills.delete', 'module' => 'procurement', 'entity' => 'bills', 'functionality' => 'delete', 'display_name' => 'Delete Vendor Bills', 'description' => 'Delete vendor bills', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Vendor Payments
            ['name' => 'procurement.payments.view', 'module' => 'procurement', 'entity' => 'payments', 'functionality' => 'view', 'display_name' => 'View Vendor Payments', 'description' => 'View vendor payments', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.payments.create', 'module' => 'procurement', 'entity' => 'payments', 'functionality' => 'create', 'display_name' => 'Create Vendor Payments', 'description' => 'Create vendor payments', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.payments.update', 'module' => 'procurement', 'entity' => 'payments', 'functionality' => 'update', 'display_name' => 'Update Vendor Payments', 'description' => 'Update vendor payments', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.payments.delete', 'module' => 'procurement', 'entity' => 'payments', 'functionality' => 'delete', 'display_name' => 'Delete Vendor Payments', 'description' => 'Delete vendor payments', 'risk_level' => 'high', 'is_active' => true],

            // Procurement Module - Planning
            ['name' => 'procurement.demand_forecasting.view', 'module' => 'procurement', 'entity' => 'demand_forecasting', 'functionality' => 'view', 'display_name' => 'View Demand Forecasting', 'description' => 'View demand forecasting', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.mrp.view', 'module' => 'procurement', 'entity' => 'mrp', 'functionality' => 'view', 'display_name' => 'View MRP', 'description' => 'View material requirements planning', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.safety_stock.manage', 'module' => 'procurement', 'entity' => 'safety_stock', 'functionality' => 'manage', 'display_name' => 'Manage Safety Stock', 'description' => 'Manage safety stock', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'procurement.seasonal_analysis.view', 'module' => 'procurement', 'entity' => 'seasonal_analysis', 'functionality' => 'view', 'display_name' => 'View Seasonal Analysis', 'description' => 'View seasonal analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.reorder_automation.manage', 'module' => 'procurement', 'entity' => 'reorder_automation', 'functionality' => 'manage', 'display_name' => 'Manage Reorder Automation', 'description' => 'Manage reorder automation', 'risk_level' => 'medium', 'is_active' => true],

            // Procurement Module - Analytics
            ['name' => 'procurement.dashboard.view', 'module' => 'procurement', 'entity' => 'dashboard', 'functionality' => 'view', 'display_name' => 'View Procurement Dashboard', 'description' => 'View procurement dashboard', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.spend_analysis.view', 'module' => 'procurement', 'entity' => 'spend_analysis', 'functionality' => 'view', 'display_name' => 'View Spend Analysis', 'description' => 'View spend analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.supplier_performance.view', 'module' => 'procurement', 'entity' => 'supplier_performance', 'functionality' => 'view', 'display_name' => 'View Supplier Performance', 'description' => 'View supplier performance', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.cost_savings.view', 'module' => 'procurement', 'entity' => 'cost_savings', 'functionality' => 'view', 'display_name' => 'View Cost Savings', 'description' => 'View cost savings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.maverick_spending.view', 'module' => 'procurement', 'entity' => 'maverick_spending', 'functionality' => 'view', 'display_name' => 'View Maverick Spending', 'description' => 'View maverick spending', 'risk_level' => 'low', 'is_active' => true],

            // Procurement Module - Reports & Settings
            ['name' => 'procurement.reports.view', 'module' => 'procurement', 'entity' => 'reports', 'functionality' => 'view', 'display_name' => 'View Procurement Reports', 'description' => 'View procurement reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.settings.view', 'module' => 'procurement', 'entity' => 'settings', 'functionality' => 'view', 'display_name' => 'View Procurement Settings', 'description' => 'View procurement settings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'procurement.settings.manage', 'module' => 'procurement', 'entity' => 'settings', 'functionality' => 'manage', 'display_name' => 'Manage Procurement Settings', 'description' => 'Manage procurement settings', 'risk_level' => 'medium', 'is_active' => true],

            // Inventory Module - Items
            ['name' => 'inventory.raw_materials.view', 'module' => 'inventory', 'entity' => 'raw_materials', 'functionality' => 'view', 'display_name' => 'View Raw Materials', 'description' => 'View raw materials inventory', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.finish_goods.view', 'module' => 'inventory', 'entity' => 'finish_goods', 'functionality' => 'view', 'display_name' => 'View Finished Goods', 'description' => 'View finished goods inventory', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.packaging.view', 'module' => 'inventory', 'entity' => 'packaging', 'functionality' => 'view', 'display_name' => 'View Packaging', 'description' => 'View packaging materials', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.consumables.view', 'module' => 'inventory', 'entity' => 'consumables', 'functionality' => 'view', 'display_name' => 'View Consumables', 'description' => 'View consumables', 'risk_level' => 'low', 'is_active' => true],

            // Inventory Module - Transactions
            ['name' => 'inventory.stock_receipts.view', 'module' => 'inventory', 'entity' => 'stock_receipts', 'functionality' => 'view', 'display_name' => 'View Stock Receipts', 'description' => 'View stock receipts', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.stock_issues.view', 'module' => 'inventory', 'entity' => 'stock_issues', 'functionality' => 'view', 'display_name' => 'View Stock Issues', 'description' => 'View stock issues', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.stock_transfers.manage', 'module' => 'inventory', 'entity' => 'stock_transfers', 'functionality' => 'manage', 'display_name' => 'Manage Stock Transfers', 'description' => 'Manage stock transfers', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'inventory.stock_adjustments.manage', 'module' => 'inventory', 'entity' => 'stock_adjustments', 'functionality' => 'manage', 'display_name' => 'Manage Stock Adjustments', 'description' => 'Manage stock adjustments', 'risk_level' => 'medium', 'is_active' => true],

            // Inventory Module - Stock Management
            ['name' => 'inventory.current_levels.view', 'module' => 'inventory', 'entity' => 'current_levels', 'functionality' => 'view', 'display_name' => 'View Current Levels', 'description' => 'View current stock levels', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.reorder_points.view', 'module' => 'inventory', 'entity' => 'reorder_points', 'functionality' => 'view', 'display_name' => 'View Reorder Points', 'description' => 'View reorder points', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.abc_analysis.view', 'module' => 'inventory', 'entity' => 'abc_analysis', 'functionality' => 'view', 'display_name' => 'View ABC Analysis', 'description' => 'View ABC analysis', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.cycle_counting.view', 'module' => 'inventory', 'entity' => 'cycle_counting', 'functionality' => 'view', 'display_name' => 'View Cycle Counting', 'description' => 'View cycle counting', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.stock.view', 'module' => 'inventory', 'entity' => 'stock', 'functionality' => 'view', 'display_name' => 'View Stock', 'description' => 'View stock', 'risk_level' => 'low', 'is_active' => true],

            // Inventory Module - Warehouses
            ['name' => 'inventory.warehouses.view', 'module' => 'inventory', 'entity' => 'warehouses', 'functionality' => 'view', 'display_name' => 'View Warehouses', 'description' => 'View warehouses', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.warehouses.manage', 'module' => 'inventory', 'entity' => 'warehouses', 'functionality' => 'manage', 'display_name' => 'Manage Warehouses', 'description' => 'Manage warehouses', 'risk_level' => 'medium', 'is_active' => true],

            // Inventory Module - Valuation & Reports
            ['name' => 'inventory.valuation.view', 'module' => 'inventory', 'entity' => 'valuation', 'functionality' => 'view', 'display_name' => 'View Valuation', 'description' => 'View inventory valuation', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.reports.view', 'module' => 'inventory', 'entity' => 'reports', 'functionality' => 'view', 'display_name' => 'View Inventory Reports', 'description' => 'View inventory reports', 'risk_level' => 'low', 'is_active' => true],

            // Inventory Module - Settings
            ['name' => 'inventory.settings.view', 'module' => 'inventory', 'entity' => 'settings', 'functionality' => 'view', 'display_name' => 'View Inventory Settings', 'description' => 'View inventory settings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.settings.manage', 'module' => 'inventory', 'entity' => 'settings', 'functionality' => 'manage', 'display_name' => 'Manage Inventory Settings', 'description' => 'Manage inventory settings', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'inventory.categories.view', 'module' => 'inventory', 'entity' => 'categories', 'functionality' => 'view', 'display_name' => 'View Categories', 'description' => 'View inventory categories', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'inventory.units.view', 'module' => 'inventory', 'entity' => 'units', 'functionality' => 'view', 'display_name' => 'View Units', 'description' => 'View units of measurement', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Employees
            ['name' => 'hrm.employees.view', 'module' => 'hrm', 'entity' => 'employees', 'functionality' => 'view', 'display_name' => 'View Employees', 'description' => 'View employees', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.employees.create', 'module' => 'hrm', 'entity' => 'employees', 'functionality' => 'create', 'display_name' => 'Create Employees', 'description' => 'Create employees', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.organizational_chart.view', 'module' => 'hrm', 'entity' => 'organizational_chart', 'functionality' => 'view', 'display_name' => 'View Organizational Chart', 'description' => 'View organizational chart', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Recruitment
            ['name' => 'hrm.job_postings.view', 'module' => 'hrm', 'entity' => 'job_postings', 'functionality' => 'view', 'display_name' => 'View Job Postings', 'description' => 'View job postings', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.candidates.view', 'module' => 'hrm', 'entity' => 'candidates', 'functionality' => 'view', 'display_name' => 'View Candidates', 'description' => 'View job candidates', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.interviews.view', 'module' => 'hrm', 'entity' => 'interviews', 'functionality' => 'view', 'display_name' => 'View Interviews', 'description' => 'View interviews', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.selection_process.view', 'module' => 'hrm', 'entity' => 'selection_process', 'functionality' => 'view', 'display_name' => 'View Selection Process', 'description' => 'View selection process', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.offer_management.view', 'module' => 'hrm', 'entity' => 'offer_management', 'functionality' => 'view', 'display_name' => 'View Offer Management', 'description' => 'View offer management', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.onboarding.view', 'module' => 'hrm', 'entity' => 'onboarding', 'functionality' => 'view', 'display_name' => 'View Onboarding', 'description' => 'View onboarding', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Attendance
            ['name' => 'hrm.attendance.view', 'module' => 'hrm', 'entity' => 'attendance', 'functionality' => 'view', 'display_name' => 'View Attendance', 'description' => 'View attendance records', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.daily_attendance.view', 'module' => 'hrm', 'entity' => 'daily_attendance', 'functionality' => 'view', 'display_name' => 'View Daily Attendance', 'description' => 'View daily attendance', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.timesheets.view', 'module' => 'hrm', 'entity' => 'timesheets', 'functionality' => 'view', 'display_name' => 'View Timesheets', 'description' => 'View timesheets', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.overtime.view', 'module' => 'hrm', 'entity' => 'overtime', 'functionality' => 'view', 'display_name' => 'View Overtime', 'description' => 'View overtime records', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.shifts.manage', 'module' => 'hrm', 'entity' => 'shifts', 'functionality' => 'manage', 'display_name' => 'Manage Shifts', 'description' => 'Manage employee shifts', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.biometric_integration.view', 'module' => 'hrm', 'entity' => 'biometric_integration', 'functionality' => 'view', 'display_name' => 'View Biometric Integration', 'description' => 'View biometric integration', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.late_early_departure.view', 'module' => 'hrm', 'entity' => 'late_early_departure', 'functionality' => 'view', 'display_name' => 'View Late/Early Departure', 'description' => 'View late/early departure records', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Leave Management
            ['name' => 'hrm.leave_requests.view', 'module' => 'hrm', 'entity' => 'leave_requests', 'functionality' => 'view', 'display_name' => 'View Leave Requests', 'description' => 'View leave requests', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.leave_approvals.approve', 'module' => 'hrm', 'entity' => 'leave_approvals', 'functionality' => 'approve', 'display_name' => 'Approve Leave Requests', 'description' => 'Approve leave requests', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'hrm.leave_balance.view', 'module' => 'hrm', 'entity' => 'leave_balance', 'functionality' => 'view', 'display_name' => 'View Leave Balance', 'description' => 'View leave balance', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.leave_policies.manage', 'module' => 'hrm', 'entity' => 'leave_policies', 'functionality' => 'manage', 'display_name' => 'Manage Leave Policies', 'description' => 'Manage leave policies', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.holiday_calendar.view', 'module' => 'hrm', 'entity' => 'holiday_calendar', 'functionality' => 'view', 'display_name' => 'View Holiday Calendar', 'description' => 'View holiday calendar', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.leave_types.manage', 'module' => 'hrm', 'entity' => 'leave_types', 'functionality' => 'manage', 'display_name' => 'Manage Leave Types', 'description' => 'Manage leave types', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.compensatory_off.view', 'module' => 'hrm', 'entity' => 'compensatory_off', 'functionality' => 'view', 'display_name' => 'View Compensatory Off', 'description' => 'View compensatory off', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Payroll
            ['name' => 'hrm.payroll.view', 'module' => 'hrm', 'entity' => 'payroll', 'functionality' => 'view', 'display_name' => 'View Payroll', 'description' => 'View payroll', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.advance_salary.view', 'module' => 'hrm', 'entity' => 'advance_salary', 'functionality' => 'view', 'display_name' => 'View Advance Salary', 'description' => 'View advance salary', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.salary_structure.manage', 'module' => 'hrm', 'entity' => 'salary_structure', 'functionality' => 'manage', 'display_name' => 'Manage Salary Structure', 'description' => 'Manage salary structure', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.payroll_processing.manage', 'module' => 'hrm', 'entity' => 'payroll_processing', 'functionality' => 'manage', 'display_name' => 'Manage Payroll Processing', 'description' => 'Manage payroll processing', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.payslips.view', 'module' => 'hrm', 'entity' => 'payslips', 'functionality' => 'view', 'display_name' => 'View Payslips', 'description' => 'View payslips', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.tax_management.manage', 'module' => 'hrm', 'entity' => 'tax_management', 'functionality' => 'manage', 'display_name' => 'Manage Tax Management', 'description' => 'Manage tax management', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.allowances_deductions.manage', 'module' => 'hrm', 'entity' => 'allowances_deductions', 'functionality' => 'manage', 'display_name' => 'Manage Allowances & Deductions', 'description' => 'Manage allowances and deductions', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.bonus_incentives.manage', 'module' => 'hrm', 'entity' => 'bonus_incentives', 'functionality' => 'manage', 'display_name' => 'Manage Bonus & Incentives', 'description' => 'Manage bonus and incentives', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.reimbursements.manage', 'module' => 'hrm', 'entity' => 'reimbursements', 'functionality' => 'manage', 'display_name' => 'Manage Reimbursements', 'description' => 'Manage reimbursements', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.final_settlement.manage', 'module' => 'hrm', 'entity' => 'final_settlement', 'functionality' => 'manage', 'display_name' => 'Manage Final Settlement', 'description' => 'Manage final settlement', 'risk_level' => 'medium', 'is_active' => true],

            // HRM Module - Benefits
            ['name' => 'hrm.insurance.manage', 'module' => 'hrm', 'entity' => 'insurance', 'functionality' => 'manage', 'display_name' => 'Manage Insurance', 'description' => 'Manage employee insurance', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.provident_fund.manage', 'module' => 'hrm', 'entity' => 'provident_fund', 'functionality' => 'manage', 'display_name' => 'Manage Provident Fund', 'description' => 'Manage provident fund', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.gratuity.manage', 'module' => 'hrm', 'entity' => 'gratuity', 'functionality' => 'manage', 'display_name' => 'Manage Gratuity', 'description' => 'Manage gratuity', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.employee_loans.manage', 'module' => 'hrm', 'entity' => 'employee_loans', 'functionality' => 'manage', 'display_name' => 'Manage Employee Loans', 'description' => 'Manage employee loans', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.wellness_programs.view', 'module' => 'hrm', 'entity' => 'wellness_programs', 'functionality' => 'view', 'display_name' => 'View Wellness Programs', 'description' => 'View wellness programs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.flexible_benefits.view', 'module' => 'hrm', 'entity' => 'flexible_benefits', 'functionality' => 'view', 'display_name' => 'View Flexible Benefits', 'description' => 'View flexible benefits', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.retirement_planning.view', 'module' => 'hrm', 'entity' => 'retirement_planning', 'functionality' => 'view', 'display_name' => 'View Retirement Planning', 'description' => 'View retirement planning', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Employee Relations
            ['name' => 'hrm.grievances.view', 'module' => 'hrm', 'entity' => 'grievances', 'functionality' => 'view', 'display_name' => 'View Grievances', 'description' => 'View employee grievances', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.disciplinary_actions.manage', 'module' => 'hrm', 'entity' => 'disciplinary_actions', 'functionality' => 'manage', 'display_name' => 'Manage Disciplinary Actions', 'description' => 'Manage disciplinary actions', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'hrm.employee_surveys.view', 'module' => 'hrm', 'entity' => 'employee_surveys', 'functionality' => 'view', 'display_name' => 'View Employee Surveys', 'description' => 'View employee surveys', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.exit_interviews.view', 'module' => 'hrm', 'entity' => 'exit_interviews', 'functionality' => 'view', 'display_name' => 'View Exit Interviews', 'description' => 'View exit interviews', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.employee_engagement.view', 'module' => 'hrm', 'entity' => 'employee_engagement', 'functionality' => 'view', 'display_name' => 'View Employee Engagement', 'description' => 'View employee engagement', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.team_building.view', 'module' => 'hrm', 'entity' => 'team_building', 'functionality' => 'view', 'display_name' => 'View Team Building', 'description' => 'View team building activities', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Compliance
            ['name' => 'hrm.compliance.view', 'module' => 'hrm', 'entity' => 'compliance', 'functionality' => 'view', 'display_name' => 'View Compliance', 'description' => 'View HR compliance', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Analytics & Reports
            ['name' => 'hrm.analytics.view', 'module' => 'hrm', 'entity' => 'analytics', 'functionality' => 'view', 'display_name' => 'View Analytics', 'description' => 'View HR analytics', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'hrm.reports.view', 'module' => 'hrm', 'entity' => 'reports', 'functionality' => 'view', 'display_name' => 'View Reports', 'description' => 'View HR reports', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Self Service
            ['name' => 'hrm.selfservice.view', 'module' => 'hrm', 'entity' => 'selfservice', 'functionality' => 'view', 'display_name' => 'View Self Service', 'description' => 'View employee self service', 'risk_level' => 'low', 'is_active' => true],

            // HRM Module - Settings
            ['name' => 'hrm.settings.manage', 'module' => 'hrm', 'entity' => 'settings', 'functionality' => 'manage', 'display_name' => 'Manage HRM Settings', 'description' => 'Manage HRM settings', 'risk_level' => 'medium', 'is_active' => true],

            // Admin Module - User Management
            ['name' => 'admin.users.view', 'module' => 'admin', 'entity' => 'users', 'functionality' => 'view', 'display_name' => 'View Users', 'description' => 'View users', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.users.create', 'module' => 'admin', 'entity' => 'users', 'functionality' => 'create', 'display_name' => 'Create Users', 'description' => 'Create users', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.users.reset-password', 'module' => 'admin', 'entity' => 'users', 'functionality' => 'reset-password', 'display_name' => 'Reset User Password', 'description' => 'Reset user passwords', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'admin.user_sessions.view', 'module' => 'admin', 'entity' => 'user_sessions', 'functionality' => 'view', 'display_name' => 'View User Sessions', 'description' => 'View user sessions', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.user_policies.manage', 'module' => 'admin', 'entity' => 'user_policies', 'functionality' => 'manage', 'display_name' => 'Manage User Policies', 'description' => 'Manage user policies', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.user_activities.view', 'module' => 'admin', 'entity' => 'user_activities', 'functionality' => 'view', 'display_name' => 'View User Activities', 'description' => 'View user activities', 'risk_level' => 'low', 'is_active' => true],

            // Admin Module - Policies & Permissions
            ['name' => 'admin.policies.view', 'module' => 'admin', 'entity' => 'policies', 'functionality' => 'view', 'display_name' => 'View Policies', 'description' => 'View policies', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.policy_permissions.view', 'module' => 'admin', 'entity' => 'policy_permissions', 'functionality' => 'view', 'display_name' => 'View Policy Permissions', 'description' => 'View policy permissions', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.policy_assignment.manage', 'module' => 'admin', 'entity' => 'policy_assignment', 'functionality' => 'manage', 'display_name' => 'Manage Policy Assignment', 'description' => 'Manage policy assignment', 'risk_level' => 'medium', 'is_active' => true],

            // Admin Module - Organization
            ['name' => 'admin.company_profile.view', 'module' => 'admin', 'entity' => 'company_profile', 'functionality' => 'view', 'display_name' => 'View Company Profile', 'description' => 'View company profile', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.branches.view', 'module' => 'admin', 'entity' => 'branches', 'functionality' => 'view', 'display_name' => 'View Branches', 'description' => 'View branches', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.branches.switch', 'module' => 'admin', 'entity' => 'branches', 'functionality' => 'switch', 'display_name' => 'Switch Branch Context', 'description' => 'Switch between branches to view data from different branches', 'risk_level' => 'high', 'is_active' => true],
            ['name' => 'admin.org_hierarchy.view', 'module' => 'admin', 'entity' => 'org_hierarchy', 'functionality' => 'view', 'display_name' => 'View Organization Hierarchy', 'description' => 'View organization hierarchy', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.system_configuration.view', 'module' => 'admin', 'entity' => 'system_configuration', 'functionality' => 'view', 'display_name' => 'View System Configuration', 'description' => 'View system configuration', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.cost_centers.view', 'module' => 'admin', 'entity' => 'cost_centers', 'functionality' => 'view', 'display_name' => 'View Cost Centers', 'description' => 'View cost centers', 'risk_level' => 'low', 'is_active' => true],

            // Admin Module - Data Management
            ['name' => 'admin.backup_restore.manage', 'module' => 'admin', 'entity' => 'backup_restore', 'functionality' => 'manage', 'display_name' => 'Manage Backup & Restore', 'description' => 'Manage backup and restore', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.import_export.manage', 'module' => 'admin', 'entity' => 'import_export', 'functionality' => 'manage', 'display_name' => 'Manage Import/Export', 'description' => 'Manage import/export', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.data_archiving.manage', 'module' => 'admin', 'entity' => 'data_archiving', 'functionality' => 'manage', 'display_name' => 'Manage Data Archiving', 'description' => 'Manage data archiving', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.data_cleanup.manage', 'module' => 'admin', 'entity' => 'data_cleanup', 'functionality' => 'manage', 'display_name' => 'Manage Data Cleanup', 'description' => 'Manage data cleanup', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.master_data.manage', 'module' => 'admin', 'entity' => 'master_data', 'functionality' => 'manage', 'display_name' => 'Manage Master Data', 'description' => 'Manage master data', 'risk_level' => 'medium', 'is_active' => true],

            // Admin Module - Audit & Compliance
            ['name' => 'admin.system_audit_logs.view', 'module' => 'admin', 'entity' => 'system_audit_logs', 'functionality' => 'view', 'display_name' => 'View System Audit Logs', 'description' => 'View system audit logs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.user_activity_logs.view', 'module' => 'admin', 'entity' => 'user_activity_logs', 'functionality' => 'view', 'display_name' => 'View User Activity Logs', 'description' => 'View user activity logs', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.compliance_reports.view', 'module' => 'admin', 'entity' => 'compliance_reports', 'functionality' => 'view', 'display_name' => 'View Compliance Reports', 'description' => 'View compliance reports', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.data_privacy.view', 'module' => 'admin', 'entity' => 'data_privacy', 'functionality' => 'view', 'display_name' => 'View Data Privacy', 'description' => 'View data privacy', 'risk_level' => 'low', 'is_active' => true],
            ['name' => 'admin.regulatory_compliance.view', 'module' => 'admin', 'entity' => 'regulatory_compliance', 'functionality' => 'view', 'display_name' => 'View Regulatory Compliance', 'description' => 'View regulatory compliance', 'risk_level' => 'low', 'is_active' => true],

            // Admin Module - Notifications
            ['name' => 'admin.email_configuration.manage', 'module' => 'admin', 'entity' => 'email_configuration', 'functionality' => 'manage', 'display_name' => 'Manage Email Configuration', 'description' => 'Manage email configuration', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.sms_settings.manage', 'module' => 'admin', 'entity' => 'sms_settings', 'functionality' => 'manage', 'display_name' => 'Manage SMS Settings', 'description' => 'Manage SMS settings', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.push_notifications.manage', 'module' => 'admin', 'entity' => 'push_notifications', 'functionality' => 'manage', 'display_name' => 'Manage Push Notifications', 'description' => 'Manage push notifications', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.notification_templates.manage', 'module' => 'admin', 'entity' => 'notification_templates', 'functionality' => 'manage', 'display_name' => 'Manage Notification Templates', 'description' => 'Manage notification templates', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.alert_rules.manage', 'module' => 'admin', 'entity' => 'alert_rules', 'functionality' => 'manage', 'display_name' => 'Manage Alert Rules', 'description' => 'Manage alert rules', 'risk_level' => 'medium', 'is_active' => true],

            // Admin Module - Workflow
            ['name' => 'admin.approval_workflows.manage', 'module' => 'admin', 'entity' => 'approval_workflows', 'functionality' => 'manage', 'display_name' => 'Manage Approval Workflows', 'description' => 'Manage approval workflows', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.business_rules.manage', 'module' => 'admin', 'entity' => 'business_rules', 'functionality' => 'manage', 'display_name' => 'Manage Business Rules', 'description' => 'Manage business rules', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.process_automation.manage', 'module' => 'admin', 'entity' => 'process_automation', 'functionality' => 'manage', 'display_name' => 'Manage Process Automation', 'description' => 'Manage process automation', 'risk_level' => 'medium', 'is_active' => true],
            ['name' => 'admin.workflow.manage', 'module' => 'admin', 'entity' => 'workflow', 'functionality' => 'manage', 'display_name' => 'Manage Workflow', 'description' => 'Manage workflow', 'risk_level' => 'medium', 'is_active' => true],

            // Admin Module - System Monitoring
            ['name' => 'admin.monitoring.view', 'module' => 'admin', 'entity' => 'monitoring', 'functionality' => 'view', 'display_name' => 'View Monitoring', 'description' => 'View system monitoring', 'risk_level' => 'low', 'is_active' => true],

            // Admin Module - License
            ['name' => 'admin.license.view', 'module' => 'admin', 'entity' => 'license', 'functionality' => 'view', 'display_name' => 'View License', 'description' => 'View license information', 'risk_level' => 'low', 'is_active' => true],
        ];
    }

    /**
     * Create CEO Full Access policy with all permissions and assign to anwar@gmail.com.
     */
    private function createCEOFullAccessPolicy(): void
    {
        $firstCompany = DB::table('companies')->first();
        $firstUser = DB::table('users')->first();

        if (!$firstCompany || !$firstUser) {
            $this->command->warn('Skipping CEO Full Access policy creation - No company or user found in database.');
            $this->command->warn('Please run company and user seeders first, then run this seeder again.');
            return;
        }

        // Create or update CEO Full Access policy (prevents duplicates via updateOrCreate)
        $ceoPolicy = Policy::updateOrCreate(
            [
                'slug' => 'ceo-full-access',
                'company_id' => $firstCompany->id,
            ],
            [
                'name' => 'CEO Full Access',
                'description' => 'Complete system access with all permissions at approve level - CEO/Owner access',
                'is_system' => true,
                'is_default' => false,
                'is_active' => true,
                'priority' => 100,
                'icon' => 'crown',
                'color' => 'gold',
                'branch_id' => null,
                'created_by' => $firstUser->id,
                'updated_by' => $firstUser->id,
                'permissions_count' => 0,
            ]
        );

        // Get all permission IDs
        $allPermissions = Permission::all()->pluck('id')->toArray();

        // Prepare sync data with approve level (highest)
        $syncData = [];
        foreach ($allPermissions as $permissionId) {
            $syncData[$permissionId] = [
                'level' => 'approve',
                'is_inherited' => false,
            ];
        }

        // Sync all permissions (handles duplicates automatically)
        $ceoPolicy->permissions()->sync($syncData);

        // Update permissions count
        $ceoPolicy->update(['permissions_count' => count($allPermissions)]);

        $this->command->info('✓ Assigned ' . count($allPermissions) . ' permissions to CEO Full Access policy.');

        // Assign CEO Full Access policy to anwar@gmail.com
        $this->assignPolicyToUser($ceoPolicy, 'anwar@gmail.com');
    }

    /**
     * Assign a policy to a user by email (prevents duplicate assignments).
     */
    private function assignPolicyToUser(Policy $policy, string $email): void
    {
        $user = User::where('email', $email)->first();

        if (!$user) {
            $this->command->warn("User with email {$email} not found. Skipping policy assignment.");
            return;
        }

        // Check if assignment already exists (prevent duplicates)
        $existingAssignment = UserPolicyAssignment::where('user_id', $user->id)
            ->where('policy_id', $policy->id)
            ->whereNull('deleted_at')
            ->first();

        if ($existingAssignment) {
            // Ensure it's active
            $existingAssignment->update([
                'is_active' => true,
                'status' => 'active',
                'expires_at' => null,
            ]);
            $this->command->info("✓ User {$email} already has '{$policy->name}' policy (ensured active).");
            return;
        }

        UserPolicyAssignment::create([
            'user_id' => $user->id,
            'policy_id' => $policy->id,
            'assigned_by' => $user->id,
            'is_active' => true,
            'status' => 'active',
            'assigned_at' => now(),
            'expires_at' => null,
            'notes' => 'Assigned via ComprehensivePermissionSeeder',
        ]);

        $this->command->info("✓ Assigned '{$policy->name}' policy to {$email}.");
    }
}
