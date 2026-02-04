<?php

namespace Database\Seeders;

use App\Models\Admin\Permission;
use Illuminate\Database\Seeder;

class PolicyPermissionSeeder extends Seeder
{
    /**
     * Seed the policy permissions table with ALL system permissions.
     *
     * Permission naming convention: {module}.{entity}.{functionality}
     * Modules: admin, hrm, finance, inventory, sales, purchase, manufacturing, project, helpdesk, asset, reports, settings, documents
     */
    public function run(): void
    {
        $permissions = [
            // ==========================================
            // ADMIN MODULE
            // ==========================================

            // User Management
            [
                'module' => 'admin',
                'entity' => 'users',
                'functionality' => 'view',
                'display_name' => 'View Users',
                'description' => 'Can view user list and details',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'admin',
                'entity' => 'users',
                'functionality' => 'create',
                'display_name' => 'Create Users',
                'description' => 'Can create new users',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'admin',
                'entity' => 'users',
                'functionality' => 'update',
                'display_name' => 'Update Users',
                'description' => 'Can update existing users',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'admin',
                'entity' => 'users',
                'functionality' => 'delete',
                'display_name' => 'Delete Users',
                'description' => 'Can delete users',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Policy Management
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'view',
                'display_name' => 'View Policies',
                'description' => 'Can view policy list and details',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'create',
                'display_name' => 'Create Policies',
                'description' => 'Can create new policies',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'update',
                'display_name' => 'Update Policies',
                'description' => 'Can update existing policies',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'delete',
                'display_name' => 'Delete Policies',
                'description' => 'Can delete policies',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'assign',
                'display_name' => 'Assign Policies',
                'description' => 'Can assign policies to users',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'admin',
                'entity' => 'policies',
                'functionality' => 'revoke',
                'display_name' => 'Revoke Policies',
                'description' => 'Can revoke policies from users',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Permission Management
            [
                'module' => 'admin',
                'entity' => 'permissions',
                'functionality' => 'view',
                'display_name' => 'View Permissions',
                'description' => 'Can view permission list and details',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'admin',
                'entity' => 'permissions',
                'functionality' => 'manage',
                'display_name' => 'Manage Permissions',
                'description' => 'Can create, update, and delete permissions',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Login Activity
            [
                'module' => 'admin',
                'entity' => 'login_activity',
                'functionality' => 'view',
                'display_name' => 'View Login Activity',
                'description' => 'Can view user login activity logs',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // ==========================================
            // HRM MODULE
            // ==========================================

            // Employees
            [
                'module' => 'hrm',
                'entity' => 'employees',
                'functionality' => 'view',
                'display_name' => 'View Employees',
                'description' => 'Can view employee list and details',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employees',
                'functionality' => 'create',
                'display_name' => 'Create Employees',
                'description' => 'Can create new employees',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employees',
                'functionality' => 'update',
                'display_name' => 'Update Employees',
                'description' => 'Can update existing employees',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employees',
                'functionality' => 'delete',
                'display_name' => 'Delete Employees',
                'description' => 'Can delete employees',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Departments
            [
                'module' => 'hrm',
                'entity' => 'departments',
                'functionality' => 'view',
                'display_name' => 'View Departments',
                'description' => 'Can view department list',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'departments',
                'functionality' => 'manage',
                'display_name' => 'Manage Departments',
                'description' => 'Can create, update, delete departments',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Designations
            [
                'module' => 'hrm',
                'entity' => 'designations',
                'functionality' => 'view',
                'display_name' => 'View Designations',
                'description' => 'Can view designation list',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'designations',
                'functionality' => 'manage',
                'display_name' => 'Manage Designations',
                'description' => 'Can create, update, delete designations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Employee Contracts
            [
                'module' => 'hrm',
                'entity' => 'contracts',
                'functionality' => 'view',
                'display_name' => 'View Contracts',
                'description' => 'Can view employee contracts',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'contracts',
                'functionality' => 'create',
                'display_name' => 'Create Contracts',
                'description' => 'Can create employee contracts',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'contracts',
                'functionality' => 'update',
                'display_name' => 'Update Contracts',
                'description' => 'Can update employee contracts',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'contracts',
                'functionality' => 'delete',
                'display_name' => 'Delete Contracts',
                'description' => 'Can delete employee contracts',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Attendance
            [
                'module' => 'hrm',
                'entity' => 'attendance',
                'functionality' => 'view',
                'display_name' => 'View Attendance',
                'description' => 'Can view attendance records',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'attendance',
                'functionality' => 'mark',
                'display_name' => 'Mark Attendance',
                'description' => 'Can mark own attendance',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'attendance',
                'functionality' => 'manage',
                'display_name' => 'Manage Attendance',
                'description' => 'Can manage all attendance records',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Attendance Policy
            [
                'module' => 'hrm',
                'entity' => 'attendance_policy',
                'functionality' => 'view',
                'display_name' => 'View Attendance Policies',
                'description' => 'Can view attendance policies',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'attendance_policy',
                'functionality' => 'manage',
                'display_name' => 'Manage Attendance Policies',
                'description' => 'Can create, update, delete attendance policies',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Working Shifts / Timesheets
            [
                'module' => 'hrm',
                'entity' => 'working_shifts',
                'functionality' => 'view',
                'display_name' => 'View Working Shifts',
                'description' => 'Can view working shifts',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'working_shifts',
                'functionality' => 'manage',
                'display_name' => 'Manage Working Shifts',
                'description' => 'Can create, update, delete working shifts',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Work Roster
            [
                'module' => 'hrm',
                'entity' => 'work_roster',
                'functionality' => 'view',
                'display_name' => 'View Work Roster',
                'description' => 'Can view work roster',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'work_roster',
                'functionality' => 'manage',
                'display_name' => 'Manage Work Roster',
                'description' => 'Can manage work roster',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Leave
            [
                'module' => 'hrm',
                'entity' => 'leave',
                'functionality' => 'view',
                'display_name' => 'View Leave',
                'description' => 'Can view leave requests',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'leave',
                'functionality' => 'apply',
                'display_name' => 'Apply Leave',
                'description' => 'Can apply for leave',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'leave',
                'functionality' => 'approve',
                'display_name' => 'Approve Leave',
                'description' => 'Can approve or reject leave requests',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Leave Types
            [
                'module' => 'hrm',
                'entity' => 'leave_types',
                'functionality' => 'view',
                'display_name' => 'View Leave Types',
                'description' => 'Can view leave types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'leave_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Leave Types',
                'description' => 'Can manage leave types',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Holidays
            [
                'module' => 'hrm',
                'entity' => 'holidays',
                'functionality' => 'view',
                'display_name' => 'View Holidays',
                'description' => 'Can view holidays',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'holidays',
                'functionality' => 'manage',
                'display_name' => 'Manage Holidays',
                'description' => 'Can manage holidays',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Payroll
            [
                'module' => 'hrm',
                'entity' => 'payroll',
                'functionality' => 'view',
                'display_name' => 'View Payroll',
                'description' => 'Can view payroll information',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'payroll',
                'functionality' => 'generate',
                'display_name' => 'Generate Payroll',
                'description' => 'Can generate payroll',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'hrm',
                'entity' => 'payroll',
                'functionality' => 'process',
                'display_name' => 'Process Payroll',
                'description' => 'Can process and approve payroll',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Payroll Period
            [
                'module' => 'hrm',
                'entity' => 'payroll_period',
                'functionality' => 'view',
                'display_name' => 'View Payroll Periods',
                'description' => 'Can view payroll periods',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'payroll_period',
                'functionality' => 'manage',
                'display_name' => 'Manage Payroll Periods',
                'description' => 'Can manage payroll periods',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Salary Components
            [
                'module' => 'hrm',
                'entity' => 'salary_components',
                'functionality' => 'view',
                'display_name' => 'View Salary Components',
                'description' => 'Can view salary components',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'salary_components',
                'functionality' => 'manage',
                'display_name' => 'Manage Salary Components',
                'description' => 'Can manage salary components',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Employee Loans
            [
                'module' => 'hrm',
                'entity' => 'employee_loans',
                'functionality' => 'view',
                'display_name' => 'View Employee Loans',
                'description' => 'Can view employee loans',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employee_loans',
                'functionality' => 'create',
                'display_name' => 'Create Employee Loans',
                'description' => 'Can create employee loans',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employee_loans',
                'functionality' => 'approve',
                'display_name' => 'Approve Employee Loans',
                'description' => 'Can approve employee loans',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Employee Commissions
            [
                'module' => 'hrm',
                'entity' => 'employee_commissions',
                'functionality' => 'view',
                'display_name' => 'View Employee Commissions',
                'description' => 'Can view employee commissions',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'employee_commissions',
                'functionality' => 'manage',
                'display_name' => 'Manage Employee Commissions',
                'description' => 'Can manage employee commissions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Employee Advance Salary
            [
                'module' => 'hrm',
                'entity' => 'advance_salary',
                'functionality' => 'view',
                'display_name' => 'View Advance Salary',
                'description' => 'Can view advance salary requests',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'advance_salary',
                'functionality' => 'create',
                'display_name' => 'Request Advance Salary',
                'description' => 'Can request advance salary',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'hrm',
                'entity' => 'advance_salary',
                'functionality' => 'approve',
                'display_name' => 'Approve Advance Salary',
                'description' => 'Can approve advance salary requests',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // ==========================================
            // FINANCE MODULE
            // ==========================================

            // Chart of Accounts
            [
                'module' => 'finance',
                'entity' => 'accounts',
                'functionality' => 'view',
                'display_name' => 'View Chart of Accounts',
                'description' => 'Can view chart of accounts',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'accounts',
                'functionality' => 'create',
                'display_name' => 'Create Accounts',
                'description' => 'Can create new accounts',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'finance',
                'entity' => 'accounts',
                'functionality' => 'update',
                'display_name' => 'Update Accounts',
                'description' => 'Can update accounts',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'finance',
                'entity' => 'accounts',
                'functionality' => 'delete',
                'display_name' => 'Delete Accounts',
                'description' => 'Can delete accounts',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Account Types
            [
                'module' => 'finance',
                'entity' => 'account_types',
                'functionality' => 'view',
                'display_name' => 'View Account Types',
                'description' => 'Can view account types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'account_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Account Types',
                'description' => 'Can manage account types',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Transactions
            [
                'module' => 'finance',
                'entity' => 'transactions',
                'functionality' => 'view',
                'display_name' => 'View Transactions',
                'description' => 'Can view financial transactions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'transactions',
                'functionality' => 'create',
                'display_name' => 'Create Transactions',
                'description' => 'Can create financial transactions',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Banks
            [
                'module' => 'finance',
                'entity' => 'banks',
                'functionality' => 'view',
                'display_name' => 'View Banks',
                'description' => 'Can view banks',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'banks',
                'functionality' => 'manage',
                'display_name' => 'Manage Banks',
                'description' => 'Can manage banks',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Bank Accounts
            [
                'module' => 'finance',
                'entity' => 'bank_accounts',
                'functionality' => 'view',
                'display_name' => 'View Bank Accounts',
                'description' => 'Can view bank accounts',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'bank_accounts',
                'functionality' => 'manage',
                'display_name' => 'Manage Bank Accounts',
                'description' => 'Can manage bank accounts',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Currencies
            [
                'module' => 'finance',
                'entity' => 'currencies',
                'functionality' => 'view',
                'display_name' => 'View Currencies',
                'description' => 'Can view currencies',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'currencies',
                'functionality' => 'manage',
                'display_name' => 'Manage Currencies',
                'description' => 'Can manage currencies',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Tax Categories
            [
                'module' => 'finance',
                'entity' => 'tax_categories',
                'functionality' => 'view',
                'display_name' => 'View Tax Categories',
                'description' => 'Can view tax categories',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'tax_categories',
                'functionality' => 'manage',
                'display_name' => 'Manage Tax Categories',
                'description' => 'Can manage tax categories',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Payment Methods
            [
                'module' => 'finance',
                'entity' => 'payment_methods',
                'functionality' => 'view',
                'display_name' => 'View Payment Methods',
                'description' => 'Can view payment methods',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'payment_methods',
                'functionality' => 'manage',
                'display_name' => 'Manage Payment Methods',
                'description' => 'Can manage payment methods',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Expenses
            [
                'module' => 'finance',
                'entity' => 'expenses',
                'functionality' => 'view',
                'display_name' => 'View Expenses',
                'description' => 'Can view expenses',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'expenses',
                'functionality' => 'create',
                'display_name' => 'Create Expenses',
                'description' => 'Can create expenses',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'expenses',
                'functionality' => 'approve',
                'display_name' => 'Approve Expenses',
                'description' => 'Can approve expenses',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Internal Transfers
            [
                'module' => 'finance',
                'entity' => 'internal_transfers',
                'functionality' => 'view',
                'display_name' => 'View Internal Transfers',
                'description' => 'Can view internal transfers',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'internal_transfers',
                'functionality' => 'create',
                'display_name' => 'Create Internal Transfers',
                'description' => 'Can create internal transfers',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Cheques
            [
                'module' => 'finance',
                'entity' => 'cheques',
                'functionality' => 'view',
                'display_name' => 'View Cheques',
                'description' => 'Can view cheques',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'cheques',
                'functionality' => 'manage',
                'display_name' => 'Manage Cheques',
                'description' => 'Can manage cheques',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // General Payment Vouchers
            [
                'module' => 'finance',
                'entity' => 'payment_vouchers',
                'functionality' => 'view',
                'display_name' => 'View Payment Vouchers',
                'description' => 'Can view general payment vouchers',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'payment_vouchers',
                'functionality' => 'create',
                'display_name' => 'Create Payment Vouchers',
                'description' => 'Can create general payment vouchers',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // General Receipt Vouchers
            [
                'module' => 'finance',
                'entity' => 'receipt_vouchers',
                'functionality' => 'view',
                'display_name' => 'View Receipt Vouchers',
                'description' => 'Can view general receipt vouchers',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'finance',
                'entity' => 'receipt_vouchers',
                'functionality' => 'create',
                'display_name' => 'Create Receipt Vouchers',
                'description' => 'Can create general receipt vouchers',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Financial Reports
            [
                'module' => 'finance',
                'entity' => 'reports',
                'functionality' => 'view',
                'display_name' => 'View Financial Reports',
                'description' => 'Can view financial reports',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // INVENTORY MODULE
            // ==========================================

            // Raw Products
            [
                'module' => 'inventory',
                'entity' => 'raw_products',
                'functionality' => 'view',
                'display_name' => 'View Raw Products',
                'description' => 'Can view raw products',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'raw_products',
                'functionality' => 'create',
                'display_name' => 'Create Raw Products',
                'description' => 'Can create raw products',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'raw_products',
                'functionality' => 'update',
                'display_name' => 'Update Raw Products',
                'description' => 'Can update raw products',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'raw_products',
                'functionality' => 'delete',
                'display_name' => 'Delete Raw Products',
                'description' => 'Can delete raw products',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Product Categories
            [
                'module' => 'inventory',
                'entity' => 'product_categories',
                'functionality' => 'view',
                'display_name' => 'View Product Categories',
                'description' => 'Can view product categories',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'product_categories',
                'functionality' => 'manage',
                'display_name' => 'Manage Product Categories',
                'description' => 'Can manage product categories',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Units
            [
                'module' => 'inventory',
                'entity' => 'units',
                'functionality' => 'view',
                'display_name' => 'View Units',
                'description' => 'Can view units of measurement',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'units',
                'functionality' => 'manage',
                'display_name' => 'Manage Units',
                'description' => 'Can manage units of measurement',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Stock
            [
                'module' => 'inventory',
                'entity' => 'stock',
                'functionality' => 'view',
                'display_name' => 'View Stock',
                'description' => 'Can view stock levels',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'inventory',
                'entity' => 'stock',
                'functionality' => 'adjust',
                'display_name' => 'Adjust Stock',
                'description' => 'Can adjust stock levels',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Stock Alerts
            [
                'module' => 'inventory',
                'entity' => 'stock_alerts',
                'functionality' => 'view',
                'display_name' => 'View Stock Alerts',
                'description' => 'Can view stock alerts',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // ==========================================
            // SALES MODULE
            // ==========================================

            // Customers
            [
                'module' => 'sales',
                'entity' => 'customers',
                'functionality' => 'view',
                'display_name' => 'View Customers',
                'description' => 'Can view customer list and details',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'customers',
                'functionality' => 'create',
                'display_name' => 'Create Customers',
                'description' => 'Can create new customers',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'customers',
                'functionality' => 'update',
                'display_name' => 'Update Customers',
                'description' => 'Can update customers',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'customers',
                'functionality' => 'delete',
                'display_name' => 'Delete Customers',
                'description' => 'Can delete customers',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Customer Types
            [
                'module' => 'sales',
                'entity' => 'customer_types',
                'functionality' => 'view',
                'display_name' => 'View Customer Types',
                'description' => 'Can view customer types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'customer_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Customer Types',
                'description' => 'Can manage customer types',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Quotations
            [
                'module' => 'sales',
                'entity' => 'quotations',
                'functionality' => 'view',
                'display_name' => 'View Quotations',
                'description' => 'Can view quotations',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'quotations',
                'functionality' => 'create',
                'display_name' => 'Create Quotations',
                'description' => 'Can create quotations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'quotations',
                'functionality' => 'update',
                'display_name' => 'Update Quotations',
                'description' => 'Can update quotations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'quotations',
                'functionality' => 'delete',
                'display_name' => 'Delete Quotations',
                'description' => 'Can delete quotations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Sale Orders
            [
                'module' => 'sales',
                'entity' => 'sale_orders',
                'functionality' => 'view',
                'display_name' => 'View Sale Orders',
                'description' => 'Can view sale orders',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_orders',
                'functionality' => 'create',
                'display_name' => 'Create Sale Orders',
                'description' => 'Can create sale orders',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_orders',
                'functionality' => 'update',
                'display_name' => 'Update Sale Orders',
                'description' => 'Can update sale orders',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_orders',
                'functionality' => 'cancel',
                'display_name' => 'Cancel Sale Orders',
                'description' => 'Can cancel sale orders',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Delivery Notes
            [
                'module' => 'sales',
                'entity' => 'delivery_notes',
                'functionality' => 'view',
                'display_name' => 'View Delivery Notes',
                'description' => 'Can view delivery notes',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'delivery_notes',
                'functionality' => 'create',
                'display_name' => 'Create Delivery Notes',
                'description' => 'Can create delivery notes',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'delivery_notes',
                'functionality' => 'update',
                'display_name' => 'Update Delivery Notes',
                'description' => 'Can update delivery notes',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Sale Invoices
            [
                'module' => 'sales',
                'entity' => 'sale_invoices',
                'functionality' => 'view',
                'display_name' => 'View Sale Invoices',
                'description' => 'Can view sale invoices',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_invoices',
                'functionality' => 'create',
                'display_name' => 'Create Sale Invoices',
                'description' => 'Can create sale invoices',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_invoices',
                'functionality' => 'update',
                'display_name' => 'Update Sale Invoices',
                'description' => 'Can update sale invoices',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'sale_invoices',
                'functionality' => 'delete',
                'display_name' => 'Delete Sale Invoices',
                'description' => 'Can delete sale invoices',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Customer Payments
            [
                'module' => 'sales',
                'entity' => 'customer_payments',
                'functionality' => 'view',
                'display_name' => 'View Customer Payments',
                'description' => 'Can view customer payments',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'customer_payments',
                'functionality' => 'create',
                'display_name' => 'Create Customer Payments',
                'description' => 'Can create customer payments',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Credit Notes
            [
                'module' => 'sales',
                'entity' => 'credit_notes',
                'functionality' => 'view',
                'display_name' => 'View Credit Notes',
                'description' => 'Can view credit notes',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'sales',
                'entity' => 'credit_notes',
                'functionality' => 'create',
                'display_name' => 'Create Credit Notes',
                'description' => 'Can create credit notes',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // ==========================================
            // PURCHASE MODULE
            // ==========================================

            // Vendors
            [
                'module' => 'purchase',
                'entity' => 'vendors',
                'functionality' => 'view',
                'display_name' => 'View Vendors',
                'description' => 'Can view vendors',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendors',
                'functionality' => 'create',
                'display_name' => 'Create Vendors',
                'description' => 'Can create vendors',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendors',
                'functionality' => 'update',
                'display_name' => 'Update Vendors',
                'description' => 'Can update vendors',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendors',
                'functionality' => 'delete',
                'display_name' => 'Delete Vendors',
                'description' => 'Can delete vendors',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Vendor Types
            [
                'module' => 'purchase',
                'entity' => 'vendor_types',
                'functionality' => 'view',
                'display_name' => 'View Vendor Types',
                'description' => 'Can view vendor types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendor_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Vendor Types',
                'description' => 'Can manage vendor types',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Purchase Requisitions
            [
                'module' => 'purchase',
                'entity' => 'purchase_requisitions',
                'functionality' => 'view',
                'display_name' => 'View Purchase Requisitions',
                'description' => 'Can view purchase requisitions',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'purchase_requisitions',
                'functionality' => 'create',
                'display_name' => 'Create Purchase Requisitions',
                'description' => 'Can create purchase requisitions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'purchase_requisitions',
                'functionality' => 'approve',
                'display_name' => 'Approve Purchase Requisitions',
                'description' => 'Can approve purchase requisitions',
                'risk_level' => 'high',
                'requires_approval' => false,
            ],

            // Local Purchase Orders
            [
                'module' => 'purchase',
                'entity' => 'purchase_orders',
                'functionality' => 'view',
                'display_name' => 'View Purchase Orders',
                'description' => 'Can view purchase orders',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'purchase_orders',
                'functionality' => 'create',
                'display_name' => 'Create Purchase Orders',
                'description' => 'Can create purchase orders',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'purchase_orders',
                'functionality' => 'update',
                'display_name' => 'Update Purchase Orders',
                'description' => 'Can update purchase orders',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'purchase_orders',
                'functionality' => 'approve',
                'display_name' => 'Approve Purchase Orders',
                'description' => 'Can approve purchase orders',
                'risk_level' => 'high',
                'requires_approval' => false,
            ],

            // Good Receive Notes
            [
                'module' => 'purchase',
                'entity' => 'good_receive_notes',
                'functionality' => 'view',
                'display_name' => 'View Good Receive Notes',
                'description' => 'Can view GRNs',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'good_receive_notes',
                'functionality' => 'create',
                'display_name' => 'Create Good Receive Notes',
                'description' => 'Can create GRNs',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'good_receive_notes',
                'functionality' => 'update',
                'display_name' => 'Update Good Receive Notes',
                'description' => 'Can update GRNs',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Vendor Bills
            [
                'module' => 'purchase',
                'entity' => 'vendor_bills',
                'functionality' => 'view',
                'display_name' => 'View Vendor Bills',
                'description' => 'Can view vendor bills',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendor_bills',
                'functionality' => 'create',
                'display_name' => 'Create Vendor Bills',
                'description' => 'Can create vendor bills',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendor_bills',
                'functionality' => 'update',
                'display_name' => 'Update Vendor Bills',
                'description' => 'Can update vendor bills',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Vendor Payments
            [
                'module' => 'purchase',
                'entity' => 'vendor_payments',
                'functionality' => 'view',
                'display_name' => 'View Vendor Payments',
                'description' => 'Can view vendor payments',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'vendor_payments',
                'functionality' => 'create',
                'display_name' => 'Create Vendor Payments',
                'description' => 'Can create vendor payments',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Debit Notes
            [
                'module' => 'purchase',
                'entity' => 'debit_notes',
                'functionality' => 'view',
                'display_name' => 'View Debit Notes',
                'description' => 'Can view debit notes',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'purchase',
                'entity' => 'debit_notes',
                'functionality' => 'create',
                'display_name' => 'Create Debit Notes',
                'description' => 'Can create debit notes',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // ==========================================
            // MANUFACTURING MODULE
            // ==========================================

            // Formulations
            [
                'module' => 'manufacturing',
                'entity' => 'formulations',
                'functionality' => 'view',
                'display_name' => 'View Formulations',
                'description' => 'Can view formulations/formulas',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'formulations',
                'functionality' => 'create',
                'display_name' => 'Create Formulations',
                'description' => 'Can create formulations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'formulations',
                'functionality' => 'update',
                'display_name' => 'Update Formulations',
                'description' => 'Can update formulations',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'formulations',
                'functionality' => 'delete',
                'display_name' => 'Delete Formulations',
                'description' => 'Can delete formulations',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Formula Types
            [
                'module' => 'manufacturing',
                'entity' => 'formula_types',
                'functionality' => 'view',
                'display_name' => 'View Formula Types',
                'description' => 'Can view formula types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'formula_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Formula Types',
                'description' => 'Can manage formula types',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Formula Versions
            [
                'module' => 'manufacturing',
                'entity' => 'formula_versions',
                'functionality' => 'view',
                'display_name' => 'View Formula Versions',
                'description' => 'Can view formula versions',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'formula_versions',
                'functionality' => 'manage',
                'display_name' => 'Manage Formula Versions',
                'description' => 'Can manage formula versions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Productions
            [
                'module' => 'manufacturing',
                'entity' => 'productions',
                'functionality' => 'view',
                'display_name' => 'View Productions',
                'description' => 'Can view productions',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'productions',
                'functionality' => 'create',
                'display_name' => 'Create Productions',
                'description' => 'Can create productions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'productions',
                'functionality' => 'update',
                'display_name' => 'Update Productions',
                'description' => 'Can update productions',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'productions',
                'functionality' => 'update_status',
                'display_name' => 'Update Production Status',
                'description' => 'Can update production status/stages',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'productions',
                'functionality' => 'delete',
                'display_name' => 'Delete Productions',
                'description' => 'Can delete productions',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Fillings
            [
                'module' => 'manufacturing',
                'entity' => 'fillings',
                'functionality' => 'view',
                'display_name' => 'View Fillings',
                'description' => 'Can view fillings',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'fillings',
                'functionality' => 'create',
                'display_name' => 'Create Fillings',
                'description' => 'Can create fillings',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'fillings',
                'functionality' => 'update',
                'display_name' => 'Update Fillings',
                'description' => 'Can update fillings',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Wastages
            [
                'module' => 'manufacturing',
                'entity' => 'wastages',
                'functionality' => 'view',
                'display_name' => 'View Wastages',
                'description' => 'Can view wastages',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'wastages',
                'functionality' => 'manage',
                'display_name' => 'Manage Wastages',
                'description' => 'Can manage wastages',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Color Codes
            [
                'module' => 'manufacturing',
                'entity' => 'color_codes',
                'functionality' => 'view',
                'display_name' => 'View Color Codes',
                'description' => 'Can view color codes',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'color_codes',
                'functionality' => 'manage',
                'display_name' => 'Manage Color Codes',
                'description' => 'Can manage color codes',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Cost Optimization
            [
                'module' => 'manufacturing',
                'entity' => 'cost_optimization',
                'functionality' => 'view',
                'display_name' => 'View Cost Optimization',
                'description' => 'Can view cost optimization data',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'cost_optimization',
                'functionality' => 'manage',
                'display_name' => 'Manage Cost Optimization',
                'description' => 'Can apply cost optimization',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Batch Sale Prices
            [
                'module' => 'manufacturing',
                'entity' => 'batch_sale_prices',
                'functionality' => 'view',
                'display_name' => 'View Batch Sale Prices',
                'description' => 'Can view batch sale prices',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'batch_sale_prices',
                'functionality' => 'manage',
                'display_name' => 'Manage Batch Sale Prices',
                'description' => 'Can manage batch sale prices',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Pipelines
            [
                'module' => 'manufacturing',
                'entity' => 'pipelines',
                'functionality' => 'view',
                'display_name' => 'View Pipelines',
                'description' => 'Can view production pipelines',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'pipelines',
                'functionality' => 'manage',
                'display_name' => 'Manage Pipelines',
                'description' => 'Can manage production pipelines',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Version Ingredients
            [
                'module' => 'manufacturing',
                'entity' => 'version_ingredients',
                'functionality' => 'view',
                'display_name' => 'View Version Ingredients',
                'description' => 'Can view formulation version ingredients',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'version_ingredients',
                'functionality' => 'manage',
                'display_name' => 'Manage Version Ingredients',
                'description' => 'Can manage formulation version ingredients',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Version Costs
            [
                'module' => 'manufacturing',
                'entity' => 'version_costs',
                'functionality' => 'view',
                'display_name' => 'View Version Costs',
                'description' => 'Can view formulation version costs',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'manufacturing',
                'entity' => 'version_costs',
                'functionality' => 'manage',
                'display_name' => 'Manage Version Costs',
                'description' => 'Can manage formulation version costs',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // PROJECT MODULE
            // ==========================================

            // Projects
            [
                'module' => 'project',
                'entity' => 'projects',
                'functionality' => 'view',
                'display_name' => 'View Projects',
                'description' => 'Can view projects',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'projects',
                'functionality' => 'create',
                'display_name' => 'Create Projects',
                'description' => 'Can create projects',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'projects',
                'functionality' => 'update',
                'display_name' => 'Update Projects',
                'description' => 'Can update projects',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'projects',
                'functionality' => 'delete',
                'display_name' => 'Delete Projects',
                'description' => 'Can delete projects',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Project Types
            [
                'module' => 'project',
                'entity' => 'project_types',
                'functionality' => 'view',
                'display_name' => 'View Project Types',
                'description' => 'Can view project types',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'project_types',
                'functionality' => 'manage',
                'display_name' => 'Manage Project Types',
                'description' => 'Can manage project types',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Clients
            [
                'module' => 'project',
                'entity' => 'clients',
                'functionality' => 'view',
                'display_name' => 'View Project Clients',
                'description' => 'Can view project clients',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'clients',
                'functionality' => 'manage',
                'display_name' => 'Manage Project Clients',
                'description' => 'Can manage project clients',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Bill of Quantities
            [
                'module' => 'project',
                'entity' => 'bill_of_quantities',
                'functionality' => 'view',
                'display_name' => 'View Bill of Quantities',
                'description' => 'Can view bill of quantities',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'bill_of_quantities',
                'functionality' => 'manage',
                'display_name' => 'Manage Bill of Quantities',
                'description' => 'Can manage bill of quantities',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Consultants
            [
                'module' => 'project',
                'entity' => 'consultants',
                'functionality' => 'view',
                'display_name' => 'View Consultants',
                'description' => 'Can view consultants',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'project',
                'entity' => 'consultants',
                'functionality' => 'manage',
                'display_name' => 'Manage Consultants',
                'description' => 'Can manage consultants',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // HELPDESK MODULE
            // ==========================================

            // Received Calls
            [
                'module' => 'helpdesk',
                'entity' => 'received_calls',
                'functionality' => 'view',
                'display_name' => 'View Received Calls',
                'description' => 'Can view received calls',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'helpdesk',
                'entity' => 'received_calls',
                'functionality' => 'create',
                'display_name' => 'Create Received Calls',
                'description' => 'Can log received calls',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'helpdesk',
                'entity' => 'received_calls',
                'functionality' => 'manage',
                'display_name' => 'Manage Received Calls',
                'description' => 'Can manage received calls',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Visitors
            [
                'module' => 'helpdesk',
                'entity' => 'visitors',
                'functionality' => 'view',
                'display_name' => 'View Visitors',
                'description' => 'Can view visitors',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'helpdesk',
                'entity' => 'visitors',
                'functionality' => 'create',
                'display_name' => 'Register Visitors',
                'description' => 'Can register visitors',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'helpdesk',
                'entity' => 'visitors',
                'functionality' => 'manage',
                'display_name' => 'Manage Visitors',
                'description' => 'Can manage visitors',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // ASSET MODULE
            // ==========================================

            // Assets
            [
                'module' => 'asset',
                'entity' => 'assets',
                'functionality' => 'view',
                'display_name' => 'View Assets',
                'description' => 'Can view assets',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'asset',
                'entity' => 'assets',
                'functionality' => 'create',
                'display_name' => 'Create Assets',
                'description' => 'Can create assets',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'asset',
                'entity' => 'assets',
                'functionality' => 'update',
                'display_name' => 'Update Assets',
                'description' => 'Can update assets',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
            [
                'module' => 'asset',
                'entity' => 'assets',
                'functionality' => 'delete',
                'display_name' => 'Delete Assets',
                'description' => 'Can delete assets',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Vehicles
            [
                'module' => 'asset',
                'entity' => 'vehicles',
                'functionality' => 'view',
                'display_name' => 'View Vehicles',
                'description' => 'Can view vehicles',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'asset',
                'entity' => 'vehicles',
                'functionality' => 'manage',
                'display_name' => 'Manage Vehicles',
                'description' => 'Can manage vehicles',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // REPORTS MODULE
            // ==========================================

            // Dashboard
            [
                'module' => 'reports',
                'entity' => 'dashboard',
                'functionality' => 'view',
                'display_name' => 'View Dashboard',
                'description' => 'Can view main dashboard',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // Sales Reports
            [
                'module' => 'reports',
                'entity' => 'sales_reports',
                'functionality' => 'view',
                'display_name' => 'View Sales Reports',
                'description' => 'Can view sales reports',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // Purchase Reports
            [
                'module' => 'reports',
                'entity' => 'purchase_reports',
                'functionality' => 'view',
                'display_name' => 'View Purchase Reports',
                'description' => 'Can view purchase reports',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // Financial Reports
            [
                'module' => 'reports',
                'entity' => 'financial_reports',
                'functionality' => 'view',
                'display_name' => 'View Financial Reports',
                'description' => 'Can view financial reports',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // Inventory Reports
            [
                'module' => 'reports',
                'entity' => 'inventory_reports',
                'functionality' => 'view',
                'display_name' => 'View Inventory Reports',
                'description' => 'Can view inventory reports',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // Manufacturing Reports
            [
                'module' => 'reports',
                'entity' => 'manufacturing_reports',
                'functionality' => 'view',
                'display_name' => 'View Manufacturing Reports',
                'description' => 'Can view manufacturing reports',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // HRM Reports
            [
                'module' => 'reports',
                'entity' => 'hrm_reports',
                'functionality' => 'view',
                'display_name' => 'View HRM Reports',
                'description' => 'Can view HRM reports',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],

            // Export Reports
            [
                'module' => 'reports',
                'entity' => 'exports',
                'functionality' => 'create',
                'display_name' => 'Export Reports',
                'description' => 'Can export reports to PDF/Excel',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],

            // ==========================================
            // SETTINGS/WORKSPACE MODULE
            // ==========================================

            // Company Settings
            [
                'module' => 'settings',
                'entity' => 'company',
                'functionality' => 'view',
                'display_name' => 'View Company Settings',
                'description' => 'Can view company settings',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'settings',
                'entity' => 'company',
                'functionality' => 'update',
                'display_name' => 'Update Company Settings',
                'description' => 'Can update company settings',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // Branches
            [
                'module' => 'settings',
                'entity' => 'branches',
                'functionality' => 'view',
                'display_name' => 'View Branches',
                'description' => 'Can view company branches',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'settings',
                'entity' => 'branches',
                'functionality' => 'manage',
                'display_name' => 'Manage Branches',
                'description' => 'Can manage company branches',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // General Settings
            [
                'module' => 'settings',
                'entity' => 'general',
                'functionality' => 'view',
                'display_name' => 'View General Settings',
                'description' => 'Can view general settings',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'settings',
                'entity' => 'general',
                'functionality' => 'update',
                'display_name' => 'Update General Settings',
                'description' => 'Can update general settings',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // System Configuration
            [
                'module' => 'settings',
                'entity' => 'system_configuration',
                'functionality' => 'view',
                'display_name' => 'View System Configuration',
                'description' => 'Can view system configuration',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'settings',
                'entity' => 'system_configuration',
                'functionality' => 'manage',
                'display_name' => 'Manage System Configuration',
                'description' => 'Can manage system configuration',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // System Configuration Profiles
            [
                'module' => 'settings',
                'entity' => 'configuration_profiles',
                'functionality' => 'view',
                'display_name' => 'View Configuration Profiles',
                'description' => 'Can view system configuration profiles',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'settings',
                'entity' => 'configuration_profiles',
                'functionality' => 'create',
                'display_name' => 'Create Configuration Profiles',
                'description' => 'Can create system configuration profiles',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'settings',
                'entity' => 'configuration_profiles',
                'functionality' => 'update',
                'display_name' => 'Update Configuration Profiles',
                'description' => 'Can update system configuration profiles',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'settings',
                'entity' => 'configuration_profiles',
                'functionality' => 'delete',
                'display_name' => 'Delete Configuration Profiles',
                'description' => 'Can delete system configuration profiles',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],
            [
                'module' => 'settings',
                'entity' => 'configuration_profiles',
                'functionality' => 'assign',
                'display_name' => 'Assign Configuration Profiles',
                'description' => 'Can assign configuration profiles to branches',
                'risk_level' => 'high',
                'requires_approval' => true,
            ],

            // ==========================================
            // DOCUMENTS MODULE
            // ==========================================

            // Document Uploads
            [
                'module' => 'documents',
                'entity' => 'attachments',
                'functionality' => 'view',
                'display_name' => 'View Attachments',
                'description' => 'Can view document attachments',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'documents',
                'entity' => 'attachments',
                'functionality' => 'upload',
                'display_name' => 'Upload Attachments',
                'description' => 'Can upload document attachments',
                'risk_level' => 'low',
                'requires_approval' => false,
            ],
            [
                'module' => 'documents',
                'entity' => 'attachments',
                'functionality' => 'delete',
                'display_name' => 'Delete Attachments',
                'description' => 'Can delete document attachments',
                'risk_level' => 'medium',
                'requires_approval' => false,
            ],
        ];

        foreach ($permissions as $permissionData) {
            $name = "{$permissionData['module']}.{$permissionData['entity']}.{$permissionData['functionality']}";

            Permission::updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $permissionData['display_name'],
                    'description' => $permissionData['description'],
                    'module' => $permissionData['module'],
                    'entity' => $permissionData['entity'],
                    'functionality' => $permissionData['functionality'],
                    'risk_level' => $permissionData['risk_level'],
                    'requires_approval' => $permissionData['requires_approval'],
                    'is_active' => true,
                ]
            );
        }

        $this->command->info('Policy permissions seeded successfully!');
        $this->command->info('Total permissions created/updated: ' . count($permissions));

        // Display summary by module
        $modules = collect($permissions)->groupBy('module');
        $this->command->info("\nPermissions by module:");
        foreach ($modules as $module => $modulePermissions) {
            $this->command->info("  - {$module}: " . count($modulePermissions) . " permissions");
        }
    }
}
