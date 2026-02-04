<?php

namespace Database\Seeders\CompanyWiseSeeder\MarhabaConsultant;

use App\Models\Finance\Account;
use App\Models\Finance\AccountType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccountSeeder extends Seeder
{
    /**
     * Seed the user's database.
     */
    public function run(): void
    {
        $accounts = [
            [
                'name' => 'Asset',
                'code' => 100,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Current Assets',
                        'code' => 110,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Cash & Cash Equivalents',
                                'code' => 111,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Cash',
                                        'code' => 111100,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Cash in Safe',
                                                'code' => 111110,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Cash in Hand',
                                                'code' => 111120,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Petty Cash',
                                                'code' => 111130,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Foreign Currency Cash',
                                                'code' => 111140,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                        ]
                                    ],
                                    [
                                        'name' => 'Bank',
                                        'code' => 111200,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Bank 1',
                                                'code' => 111210,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Bank 2',
                                                'code' => 111220,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Bank 3',
                                                'code' => 111230,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'E-Dirham Card',
                                        'code' => 111300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Top-Up Cards',
                                        'code' => 111400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Accounts Receivable',
                                'code' => 112,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Accounts Receivable',
                                        'code' => 112100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Un-Billed Accounts Receivable',
                                        'code' => 112200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Inventory',
                                'code' => 113,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Inventory - Items',
                                        'code' => 113100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Inventory - Finished Goods',
                                        'code' => 113200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Inventory - Produced Goods',
                                        'code' => 113300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Other Current Assets',
                                'code' => 114,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Tax Receivable',
                                        'code' => 114100,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'VAT Input',
                                                'code' => 114110,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'WHT Receivable',
                                                'code' => 114120,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Withhold Income Tax',
                                                'code' => 114130,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Prepayments',
                                        'code' => 114200,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Prepaid Rent',
                                                'code' => 114210,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Prepaid Insurance',
                                                'code' => 114220,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Advances',
                                        'code' => 114300,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Staff Advances',
                                                'code' => 114310,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Deposits',
                                        'code' => 114400,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Visa Deposits',
                                                'code' => 114410,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Electricity Deposits',
                                                'code' => 114420,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Deposit with Lessor',
                                                'code' => 114430,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Loans',
                                        'code' => 114500,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Loan to Associate Co.',
                                                'code' => 114510,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Loan to Outsiders',
                                                'code' => 114520,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'name' => 'Non-Current Assets',
                        'code' => 120,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Fixed Assets - Tangible',
                                'code' => 121,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Land & Building',
                                        'code' => 121100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Plant & Machinery',
                                        'code' => 121200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Auto Vehicles',
                                        'code' => 121300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Furniture & Fixtures',
                                        'code' => 121400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Computers & Equipments',
                                        'code' => 121500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Fixed Assets - Intangible',
                                'code' => 122,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Goodwill',
                                        'code' => 122100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Patents',
                                        'code' => 122200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Trademarks',
                                        'code' => 122300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Copyrights',
                                        'code' => 122400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Software',
                                        'code' => 122500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Other Non-Current Assets',
                                'code' => 123,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Preliminary Expenses',
                                        'code' => 123100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Deferred Expenses',
                                        'code' => 123200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Liability',
                'code' => 200,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Current Liabilities',
                        'code' => 210,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Bank Financing',
                                'code' => 211,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Running Finance',
                                        'code' => 211100,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ],
                                    [
                                        'name' => 'Bank Overdrawn',
                                        'code' => 211200,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ]
                                ],
                            ],
                            [
                                'name' => 'Accounts Payable',
                                'code' => 212,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Accounts Payable',
                                        'code' => 212100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Un-Billed Accounts Payable',
                                        'code' => 212200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Other Current Liabilities',
                                'code' => 213,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Tax Payable',
                                        'code' => 213100,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'VAT Output',
                                                'code' => 213110,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ],
                                            [
                                                'name' => 'WHT Payable',
                                                'code' => 213120,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ],
                                            [
                                                'name' => 'Withhold Sale Tax',
                                                'code' => 213130,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Accrued Expenses',
                                        'code' => 213200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Provisions',
                                        'code' => 213300,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Provision for Bad Debts',
                                                'code' => 213310,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ],
                                            [
                                                'name' => 'Provision for Depreciation',
                                                'code' => 213320,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ],
                                        ]
                                    ],
                                    [
                                        'name' => 'Payroll Liabilities',
                                        'code' => 213400,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Salary Payable',
                                                'code' => 213410,
                                                'created_at' => now(),
                                                'updated_at' => now(),
                                            ],
                                        ]
                                    ],
                                    [
                                        'name' => 'Current Portion of Bank Loans',
                                        'code' => 213500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Short Term Loan from Directors',
                                        'code' => 213600,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Short Term Loan from Outsider',
                                        'code' => 213700,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                ]
                            ]
                        ]
                    ],
                    [
                        'name' => 'Long Term Liabilities',
                        'code' => 220,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Loans',
                                'code' => 221,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Bank Loans',
                                        'code' => 221100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Loan from Associate Co.',
                                        'code' => 221200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Long Term Loan from Directors',
                                        'code' => 221300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Long Term Loan from Outsiders',
                                        'code' => 221400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Other Long Term Liabilities',
                                'code' => 222,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Bank Loans',
                                        'code' => 222100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Building Leasing',
                                        'code' => 222200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Equity',
                'code' => 300,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Owner\'s Equity',
                        'code' => 310,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Owner\'s Equity Account',
                                'code' => 311,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Owner\'s Drawing Account',
                                'code' => 312,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ],
                    [
                        'name' => 'Retained Earnings',
                        'code' => 320,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Retained Earnings',
                                'code' => 321,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ],
                    [
                        'name' => 'Profit & Loss for the Year',
                        'code' => 330,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Profit & Loss Account',
                                'code' => 331,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Operating Income',
                'code' => 400,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Sales Income',
                        'code' => 410,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Income from Sales',
                                'code' => 411100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ],
                    [
                        'name' => 'Services Income',
                        'code' => 420,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Income from Services',
                                'code' => 421100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ],
                    [
                        'name' => 'Un-Earned Income',
                        'code' => 490,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Un-Earned Income',
                                'code' => 491100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Cost of Goods Sold',
                'code' => 500,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Fixed Cost',
                        'code' => 510,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Factory Rent',
                                'code' => 511100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Factory Insurance',
                                'code' => 511200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ],
                    [
                        'name' => 'Variable Cost',
                        'code' => 520,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Raw Material-CGS',
                                'code' => 521100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Purchases[CGS]',
                                'code' => 521200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                        ]
                    ],
                    [
                        'name' => 'Direct Expenses',
                        'code' => 522,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Salaries & Wages',
                                'code' => 522100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Fuel & Energy Exp.',
                                'code' => 522200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Storage & Handling Exp.',
                                'code' => 522300,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Wastage In Production',
                                'code' => 522400,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Cost of Goods Delivered',
                                'code' => 522500, // Next available code in this sequence
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                        ]
                    ],
                    [
                        'name' => 'Indirect Expenses',
                        'code' => 523,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Commission on Purchase',
                                'code' => 523100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Discount on Purchases',
                                'code' => 523200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Operating Expenses',
                'code' => 600,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Selling Expenses',
                        'code' => 610,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Advertising Expenses',
                                'code' => 611100,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Other Selling Expenses',
                                'code' => 612,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Commission on Sales',
                                        'code' => 612100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Discount on Sales',
                                        'code' => 612200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'name' => 'Administrative Expenses',
                        'code' => 620,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Salaries & Benefits',
                                'code' => 621,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Director\'s Remuneration',
                                        'code' => 621100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Basic Salaries',
                                        'code' => 621200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Traveling Allowances',
                                        'code' => 621300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'House Rent Allowances',
                                        'code' => 621400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Other Allowances',
                                        'code' => 621500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Wages for Temporary Workers',
                                        'code' => 621600,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Annual Leave Salary',
                                        'code' => 621700,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'End Service Gratuity',
                                        'code' => 621800,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Communication & Utilities',
                                'code' => 622,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Telephone & Fax',
                                        'code' => 622100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Mobile Phone Expenses',
                                        'code' => 622200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Internet Expenses',
                                        'code' => 622300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Electricity & Water Expenses',
                                        'code' => 622400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Legal & Professional Expenses',
                                'code' => 623,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Licenses & Permits',
                                        'code' => 623100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Visa Expenses',
                                        'code' => 623200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Sponsorship Expenses',
                                        'code' => 623300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Lawyer Fee',
                                        'code' => 623400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Fines & Penalties',
                                        'code' => 623500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Auditor\'s Fee',
                                        'code' => 623600,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Parking, Salik & Gatepass',
                                        'code' => 623700,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Other Admin Expenses',
                                'code' => 624,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Office Rent',
                                        'code' => 624100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Insurance Expenses',
                                        'code' => 624200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Staff Accommodation Exp.',
                                        'code' => 624300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Meals & Entertainment Expenses',
                                        'code' => 624400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Office Supplies',
                                        'code' => 624500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Vehicles Running Expenses',
                                        'code' => 624600,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Petrol, Oil & Lubricants',
                                                'code' => 624610,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Vehicles Registration Expenses',
                                                'code' => 624620,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Repair & Maintenance',
                                        'code' => 624700,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                        'children' => [
                                            [
                                                'name' => 'Vehicles Repair',
                                                'code' => 624710,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Office Equipment Repair',
                                                'code' => 624720,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ],
                                            [
                                                'name' => 'Other Repairs',
                                                'code' => 624730,
                                                'created_at' => now(),
                                                'updated_at' => now()
                                            ]
                                        ]
                                    ],
                                    [
                                        'name' => 'Miscellaneous Expenses',
                                        'code' => 624800,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Finance & Interest Expenses',
                                'code' => 628,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Bank Service Charges',
                                        'code' => 628100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Finance Charges',
                                        'code' => 628200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Interest on Bank Overdrawn',
                                        'code' => 628300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Interest on Loans',
                                        'code' => 628400,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Exchange Gain & Loss',
                                        'code' => 628500,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ],
                            [
                                'name' => 'Depreciation & Amortization',
                                'code' => 629,
                                'created_at' => now(),
                                'updated_at' => now(),
                                'children' => [
                                    [
                                        'name' => 'Depreciation Expenses',
                                        'code' => 629100,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Amortization Expenses',
                                        'code' => 629200,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ],
                                    [
                                        'name' => 'Bad-Debts for Current Year',
                                        'code' => 629300,
                                        'created_at' => now(),
                                        'updated_at' => now()
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Non-Operating Income',
                'code' => 700,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Other Income',
                        'code' => 710,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Interest Income',
                                'code' => 711200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Income on Sale of Assets',
                                'code' => 711300,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Increase In Inventory',
                                'code' => 711400,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ]
                ]
            ],
            [
                'name' => 'Non-Operating Expenses',
                'code' => 800,
                'created_at' => now(),
                'updated_at' => now(),
                'children' => [
                    [
                        'name' => 'Other Expenses',
                        'code' => 810,
                        'created_at' => now(),
                        'updated_at' => now(),
                        'children' => [
                            [
                                'name' => 'Charitable Contributions',
                                'code' => 811200,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Loss on Sale of Assets',
                                'code' => 811300,
                                'created_at' => now(),
                                'updated_at' => now()
                            ],
                            [
                                'name' => 'Decrease In Inventory',
                                'code' => 811400,
                                'created_at' => now(),
                                'updated_at' => now()
                            ]
                        ]
                    ]
                ]
            ]
        ];
        $userDetails = User::query()->where('email', 'asif@gmail.com')->first();
        foreach ($accounts as $accountTypeData) {
            $accountType = AccountType::query()
                ->where([
                    'name' => $accountTypeData['name'],
                    'code' => $accountTypeData['code']
                ])
                ->first();

            if (isset($accountTypeData['children'])) {
                foreach ($accountTypeData['children'] as $accountData) {
                    $this->createAccount($accountData, $accountType->id, $userDetails->registeredCompany->id, $userDetails->registeredBranch->id, $userDetails->id, $userDetails->id);
                }
            }
        }
    }

    function createAccount($accountData, $accountTypeId, $companyId, $branchId, $createdBy, $updatedBy, $parentId = null): void
    {
        $account = Account::query()->create([
            'name' => $accountData['name'],
            'code' => $accountData['code'],
            'account_type_id' => $accountTypeId,
            'created_at' => $accountData['created_at'],
            'updated_at' => $accountData['updated_at'],
            'parent_id' => $parentId,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'created_by' => $createdBy,
            'updated_by' => $updatedBy
        ]);

        if (isset($accountData['children'])) {
            foreach ($accountData['children'] as $childData) {
                $this->createAccount($childData, $accountTypeId, $companyId, $branchId, $createdBy, $updatedBy, $account->id);
            }
        }
    }
}
