<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\AccountType;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\Production;
use App\Models\Purchase\DebitNote;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPayment;
use App\Models\Sale\CreditNote;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\SaleInvoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AccountController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $accountTypes = AccountType::with('accounts')->get();
            $accountTypesArray = $accountTypes->toArray();
            foreach ($accountTypesArray as &$accountType) {
                // Calculate totals for the top-level AccountType
                $accountType['accounts'] = $this->calculateTotalsWithTransactions($accountType['accounts']);
                $accountType['totals'] = $this->calculateTotalsForAccountType($accountType['accounts']);
            }
            return $accountTypesArray;
        }, 'Account retrieved successfully.', 'Account retrieval failed.');
    }

    function calculateTotalsWithTransactions($accounts)
    {
        foreach ($accounts as &$account) {
            // First, calculate totals for the current account
            $account['totals'] = $this->calculateTotalForAccount($account);

            // Ensure increase_on and decrease_on are included
            if (!isset($account['increase_on'])) {
                $account['increase_on'] = null;
            }
            if (!isset($account['decrease_on'])) {
                $account['decrease_on'] = null;
            }

            if (isset($account['accounts']) && !empty($account['accounts'])) {
                // Recurse into children first
                $account['accounts'] = $this->calculateTotalsWithTransactions($account['accounts']);

                // Then sum the children totals into the parent
                foreach ($account['accounts'] as $child) {
                    $account['totals']['debit'] += $child['totals']['debit'];
                    $account['totals']['credit'] += $child['totals']['credit'];
                    $account['totals']['balance'] += $child['totals']['balance'];
                }
            }
        }
        return $accounts;
    }

    function calculateTotalForAccount($account)
    {
        $debitTotal = 0;
        $creditTotal = 0;
        $balance = 0;

        // Calculate debit and credit totals for the current account
        if (isset($account['transactions']) && sizeof($account['transactions']) > 0) {
            foreach ($account['transactions'] as $transaction) {
                if (in_array($account['account_type_id'], [1, 5, 6, 8])) {
                    if ($transaction['type'] == 'debit') {
                        $debitTotal += $transaction['amount'];
                        $balance += $transaction['amount'];
                    } else {
                        $creditTotal += $transaction['amount'];
                        $balance -= $transaction['amount'];
                    }
                } else {
                    if ($transaction['type'] == 'credit') {
                        $creditTotal += $transaction['amount'];
                        $balance += $transaction['amount'];
                    } else {
                        $debitTotal += $transaction['amount'];
                        $balance -= $transaction['amount'];
                    }
                }
            }
        }

        return [
            'debit' => $debitTotal,
            'credit' => $creditTotal,
            'balance' => $balance
        ];
    }

    function calculateTotalsForAccountType($accounts)
    {
        $totals = ['debit' => 0, 'credit' => 0, 'balance' => 0];

        foreach ($accounts as $account) {
            if (isset($account['totals'])) {
                $totals['debit'] += $account['totals']['debit'];
                $totals['credit'] += $account['totals']['credit'];
                $totals['balance'] += $account['totals']['balance'];
            }
        }

        return $totals;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'account_type_id' => 'required|exists:account_types,id',
                'parent_id' => 'nullable|exists:accounts,id',
                'increase_on' => 'required|in:debit,credit',
                'decrease_on' => 'required|in:debit,credit',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Generate code
            $code = $this->generateAccountCode($request->account_type_id, $request->parent_id);

            $account = Account::create([
                'name' => $request->name,
                'code' => $code,
                'account_type_id' => $request->account_type_id,
                'parent_id' => $request->parent_id,
                'increase_on' => $request->increase_on,
                'decrease_on' => $request->decrease_on,
                'description' => $request->description,
                'is_active' => $request->is_active ?? true,
            ]);

            return $account;
        }, 'Account created successfully.', 'Account creation failed.');
    }

    /**
     * Generate account code based on account type and parent
     */
    private function generateAccountCode($accountTypeId, $parentId = null)
    {
        if ($parentId) {
            // Child account: Use parent code + sequential number
            $parent = Account::find($parentId);
            $lastChild = Account::where('parent_id', $parentId)
                ->orderBy('id', 'desc')
                ->first();
            
            if ($lastChild) {
                // Extract the numeric part after parent code and increment
                $parentCodeLength = strlen($parent->code);
                $childNumber = intval(substr($lastChild->code, $parentCodeLength)) + 1;
                $code = $parent->code . str_pad($childNumber, 2, '0', STR_PAD_LEFT);
            } else {
                // First child
                $code = $parent->code . '01';
            }
        } else {
            // Top-level account: Use account_type code + sequential number
            $accountType = AccountType::find($accountTypeId);
            $lastAccount = Account::where('account_type_id', $accountTypeId)
                ->whereNull('parent_id')
                ->orderBy('id', 'desc')
                ->first();
            
            if ($lastAccount) {
                // Extract the numeric part after account type code and increment
                $typeCodeLength = strlen($accountType->code);
                $accountNumber = intval(substr($lastAccount->code, $typeCodeLength)) + 1;
                $code = $accountType->code . str_pad($accountNumber, 2, '0', STR_PAD_LEFT);
            } else {
                // First account for this type
                $code = $accountType->code . '00';
            }
        }

        return $code;
    }

    /**
     * Display the specified resource.
     */
    public function show(Account $account)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Account $account)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Account $account)
    {
        return $this->doDBTransaction(function () use ($request, $account) {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'account_type_id' => 'required|exists:account_types,id',
                'parent_id' => 'nullable|exists:accounts,id',
                'increase_on' => 'required|in:debit,credit',
                'decrease_on' => 'required|in:debit,credit',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $account->update([
                'name' => $request->name,
                'account_type_id' => $request->account_type_id,
                'parent_id' => $request->parent_id,
                'increase_on' => $request->increase_on,
                'decrease_on' => $request->decrease_on,
                'description' => $request->description,
                'is_active' => $request->is_active ?? $account->is_active,
            ]);

            return $account;
        }, 'Account updated successfully.', 'Account update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Account $account)
    {
        //
    }

    public function accountList(AccountType $accountType)
    {
        return $this->doDBTransaction(function () use ($accountType) {
            $accounts = Account::query()
                ->orderBy('code');

            if ($accountType != '0') {
                $accounts = $accounts->where('account_type', $accountType);
            }
            return $accounts->get();
        }, 'Account retrieved successfully.', 'Account retrieval failed.');

    }

    public function accountTypeList(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                if (isset($request->account_type_ids) and $request->account_type_ids != null) {
                    $accountList = AccountType::query()->with('accounts')->whereIn('id', $request->account_type_ids)->get();
                } elseif (isset($request->loan_approval) && $request->loan_approval == true) {
                    // For loan approval, return all account types but filter accounts in Asset type
                    $accountList = AccountType::query()
                        ->with(['accounts' => function($query) {
                            // Load children relationship for filtering
                            $query->with('children')->orderBy('code');
                        }])
                        ->get();
                    
                    // Filter accounts for Asset type to show only Cash & Bank (code starting with 111)
                    foreach ($accountList as $accountType) {
                        if ($accountType->code === '100') { // Asset type
                            $accountType->accounts = $accountType->accounts
                                ->filter(function($account) {
                                    return strpos($account->code, '111') === 0 // Cash & Cash Equivalents
                                        && $account->parent_id !== null
                                        && count($account->children) === 0; // No children
                                })
                                ->values();
                        }
                    }
                } else {
                    $accountList = AccountType::query()->with('accounts')->get();
                }
                return $accountList;
            },
            'Account Type retrieved successfully.',
            'Account Type retrieval failed.'
        );
    }

    public function accountListByParent(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $accounts = Account::query()
                ->where('parent_id', $request->parent_id)
                ->where('account_type_id', $request->account_type_id)
                ->get();
            return $accounts;
        }, 'Account retrieved successfully.', 'Account retrieval failed.');
    }

    public function getGeneralJournal(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $whereClause = '1=1 ';
            if ($request->from_date) {
                $whereClause .= "AND created_at >= '" . date('Y-m-d', strtotime($request->from_date)) . "' ";
            }
            if ($request->to_date) {
                $whereClause .= "AND created_at <= '" . date('Y-m-d', strtotime($request->to_date)) . "' ";
            }

            $accountTransactions = AccountTransaction::query()
                ->with(['account'])
                ->whereRaw($whereClause)
                ->orderBy('created_at', 'desc')
                ->get();

            return $accountTransactions->map(function ($transaction) {
                return [
                    'created_at' => $transaction->created_at,
                    'transaction_code' => $transaction->transaction_code,
                    'document_no' => $this->getDocumentNumber($transaction->transaction_through, $transaction->source_id),
                    'transaction_through' => $transaction->transaction_through,
                    'description' => $transaction->description,
                    'account_name' => $transaction->account->code . ' - ' . $transaction->account->name,
                    'debit' => $transaction->type === 'debit' ? $transaction->amount : 0,
                    'credit' => $transaction->type === 'credit' ? $transaction->amount : 0,
                ];
            });
        }, 'General Journal retrieved successfully.', 'General Journal retrieval failed.');
    }

    public function getModel($type)
    {
        return match ($type) {
            'raw_product' => RawProduct::class,
            'production' => Production::class,
            'filling' => Filling::class,
            'delivery_note' => DeliveryNote::class,
            'sale_invoice' => SaleInvoice::class,
            'customer_payment' => CustomerPayment::class,
            'good_receive_note' => GoodReceiveNote::class,
            'vendor_bill' => VendorBill::class,
            'vendor_bill_payment' => VendorPayment::class,
            'credit_note' => CreditNote::class,
            'debit_note' => DebitNote::class,
            'user' => User::class,
            'customer' => Customer::class,
            'vendor' => Vendor::class,
            'general_payment_voucher' => GeneralPaymentVoucher::class,
            default => null,
        };
    }

    public function getDocumentNumber($type, $id)
    {
        if ($this->getModel($type)) {
            $data = $this->getModel($type)::query()->withTrashed()->find($id);
            if ($data) {
                return match ($type) {
                    'raw_product' => $data->item_code,
                    'production' => $data->batch_number,
                    'filling' => $data->filling_code,
                    'delivery_note' => $data->delivery_note_code,
                    'sale_invoice' => $data->sale_invoice_code,
                    'customer_payment' => $data->payment_code,
                    'good_receive_note' => $data->grn_number,
                    'vendor_bill' => $data->bill_number,
                    'vendor_bill_payment' => $data->payment_code,
                    'credit_note' => $data->credit_note_code,
                    'debit_note' => $data->debit_note_code,
                    'customer' => $data->customer_code,
                    'vendor' => $data->vendor_number,
                    'general_payment_voucher' => $data->payment_voucher_code,
                    default => null,
                };
            } else {
                return '';
            }
        } else {
            return '';
        }

    }

    public function getConfiguration()
    {
        return $this->doDBTransaction(function () {
            $user = auth()->user();
            return AccountingConfiguration::query()
                ->where('company_id', $user->company_id)
                ->where('branch_id', $user->branch_id)
                ->get();
        }, 'Accounting Configuration retrieved successfully.', 'Accounting Configuration retrieval failed.');
    }

    public function storeConfiguration(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $configurations = $request->all();
            foreach ($configurations as $configuration) {
                $account = Account::query()->where('code', $configuration['account_id'])->first();
                $data = [
                    'accounting_category' => $configuration['accounting_category'],
                    'name' => $configuration['name'],
                    'account_id' => $account->id,
                    'increase' => $configuration['increase'],
                    'decrease' => $configuration['decrease'],
                ];
                $exist = AccountingConfiguration::query()
                    ->where('accounting_category', $configuration['accounting_category'])
                    ->where('name', $configuration['name'])
                    ->first();

                if ($exist) {
                    $exist->update($data);
                } else {
                    AccountingConfiguration::query()->create($data);
                }
            }
        }, 'Accounting Configuration updated successfully.', 'Accounting Configuration update failed.');
    }

    public function accountsByCategory(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                return Account::query()
                    ->whereIn('account_type_id', $request->account_type_ids)
                    ->whereNotNull('parent_id') // Filter accounts whose parent_id is not null
                    ->doesntHave('children') // Filter accounts that have no children
                    ->get();
            },
            'Accounts retrieved successfully.',
            'Accounts retrieval failed.'
        );
    }

    /**
     * Check account balance
     */
    public function checkBalance(Request $request)
    {
        $request->validate([
            'account_id' => 'required|integer|exists:accounts,id',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $account = Account::find($request->account_id);
                
                if (!$account) {
                    throw new \Exception('Account not found.');
                }

                // Use the same calculation method as account list
                $calculations = $this->calculateTotalForAccount($account);
                $balance = $calculations['balance'] ?? 0;

                return [
                    'account_id' => $account->id,
                    'account_name' => $account->name,
                    'account_code' => $account->code,
                    'balance' => $balance,
                    'has_balance' => $balance > 0,
                    'message' => $balance <= 0 ? 'Selected account has 0 balance. Please perform a Contra Transaction to get balance.' : null,
                    'calculations' => $calculations // Include for debugging
                ];
            },
            'Account balance retrieved successfully.',
            'Failed to retrieve account balance.'
        );
    }

    public function getLeafAccounts($code)
    {
        return $this->doDBTransaction(
            function () use ($code) {
                $accounts = Account::getLeafAccounts($code);
                foreach ($accounts as $account) {
                    $account->calculations = $this->calculateTotalForAccount($account);
                }
                return $accounts;
            },
            'Leaf Accounts retrieved successfully.',
            'Leaf Accounts retrieval failed.'
        );
    }

    public function getPaymentAccounts()
    {
        return $this->doDBTransaction(
            function () {
                // Get Cash & Cash Equivalents account type (usually ID 1 based on your screenshot showing "111 - Cash & Cash Equivalents")
                $cashEquivalentsType = AccountType::where('code', '111')->first();
                
                if (!$cashEquivalentsType) {
                    return collect([]);
                }

                // Get only leaf accounts (no children) from Cash & Cash Equivalents
                $accounts = Account::query()
                    ->where('account_type_id', $cashEquivalentsType->id)
                    ->whereNotNull('parent_id') // Ensure it's a child account
                    ->doesntHave('children') // Ensure it has no children (leaf node)
                    ->orderBy('code')
                    ->get();

                return $accounts;
            },
            'Payment accounts retrieved successfully.',
            'Payment accounts retrieval failed.'
        );
    }
}
