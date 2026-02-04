<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountTransaction;
use Illuminate\Http\Request;

class AccountTransactionController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $accountTransactions = AccountTransaction::query()
            ->with(['account', 'source'])
//            ->orderBy('created_at', 'desc')
            ->get();
        return $this->sendResponse($accountTransactions, 'Account Transactions retrieved successfully.');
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

            if ($request->nature == 'add') {
                $accountTransaction = new AccountTransaction();
                $accountTransaction->transaction_code = generateCode('account_transaction')['account_transaction'];
                $accountTransaction->account_id = $request->account_to_id;
                $accountTransaction->type = 'credit';
                $accountTransaction->source = 'manual';
                $accountTransaction->amount = $request->amount;
                $accountTransaction->description = $request->description;
                $accountTransaction->created_by = auth()->id();
                $accountTransaction->updated_by = auth()->id();
                $accountTransaction->save();
            } elseif ($request->nature == 'transfer') {

                $debit = [
                    'transaction_code' => generateCode('account_transaction')['account_transaction'],
                    'account_id' => $request->account_from_id,
                    'type' => 'debit',
                    'source' => 'transfer',
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                $accountTransaction = AccountTransaction::query()->create($debit);

                $credit = [
                    'transaction_code' => generateCode('account_transaction')['account_transaction'],
                    'account_id' => $request->account_to_id,
                    'type' => 'credit',
                    'source' => 'transfer',
                    'amount' => $request->amount,
                    'description' => $request->description,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                $accountTransaction = AccountTransaction::query()->create($credit);
            } else {
                $accountTransaction = [];
            }
            return $accountTransaction;
        }, 'Account Transaction created successfully.', 'Account Transaction creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(AccountTransaction $accountTransaction)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(AccountTransaction $accountTransaction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, AccountTransaction $accountTransaction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AccountTransaction $accountTransaction)
    {
        //
    }

//    public function getTransactionByAccount(Request $request)
//    {
//        return $this->doDBTransaction(
//            function () use ($request) {
//                $account = Account::query()->find($request->account_id);
//                $accountController = new AccountController();
//
//                // Initialize an empty array to store the transactions
//                $transactions = [];
//
//                // Recursive function to gather transactions from an account and its children
//                $gatherTransactions = function ($account) use (&$transactions, &$gatherTransactions) {
//                    // If the account has transactions, add them to the transactions array
//                    if ($account->transactions()->exists()) {
//                        // Eager load the account relationship
//                        $accountTransactions = $account->transactions()->with('account')->get()->toArray();
//                        $transactions = array_merge($transactions, $accountTransactions);
//                    }
//
//                    // If the account has child accounts, recursively gather their transactions
//                    if ($account->accounts()->exists()) {
//                        foreach ($account->accounts as $childAccount) {
//                            $gatherTransactions($childAccount);
//                        }
//                    }
//                };
//
//                // Start gathering transactions from the specified account
//                $gatherTransactions($account);
//
//                // Prepare the final transactions with the required structure
//                $finalTransactions = [];
//
//                $fromDate = $request->from_date;
//                $toDate = $request->to_date;
//                foreach ($transactions as $transaction) {
//
//                    $arr = [
//                        'created_at' => $transaction['created_at'],
//                        'document_no' => $accountController->getDocumentNumber($transaction['transaction_through'], $transaction['source_id']),
//                        'transaction_through' => $transaction['transaction_through'],
//                        'description' => $transaction['description'],
//                        'account_name' => $transaction['account']['code'] . ' - ' . $transaction['account']['name'],
//                        'debit' => $transaction['type'] === 'debit' ? $transaction['amount'] : 0,
//                        'credit' => $transaction['type'] === 'credit' ? $transaction['amount'] : 0,
//                    ];
//
//                    if (in_array($transaction['account']['account_type_id'], [1, 5, 6, 8])) {
//                        // Asset, COGS, Operating Expenses, Non-Operating Expenses: Debit increases balance, Credit decreases it
//                        $arr['balance'] = $arr['debit'] - $arr['credit'];
//                    } else {
//                        // Liability, Equity, Income, Non-Operating Income: Credit increases balance, Debit decreases it
//                        $arr['balance'] = $arr['credit'] - $arr['debit'];
//                    }
//
//                    $finalTransactions[] = $arr;
//                }
//
//                return $finalTransactions ?? [];
//            },
//            'Account Transaction retrieved successfully.',
//            'Account Transaction retrieval failed.'
//        );
//    }
    public function getTransactionByAccount(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $account = Account::query()->where('code', $request->account_id)->orWhere('id', $request->account_id)->first();
//                dd($request->all(), $account);
                $accountController = new AccountController();

                // Initialize an empty array to store the transactions
                $transactions = [];

                // Get the date filters from the request
                $fromDate = $request->from_date;
                $toDate = $request->to_date;

                // Recursive function to gather transactions from an account and its children
                $gatherTransactions = function ($account) use (&$transactions, &$gatherTransactions, $fromDate, $toDate) {
                    // If the account has transactions, add them to the transactions array
                    if ($account->transactions()->exists()) {
                        // Query transactions with optional date filters
                        $query = $account->transactions()->with('account');

                        if ($fromDate) {
                            $query->whereDate('created_at', '>=', $fromDate);
                        }

                        if ($toDate) {
                            $query->whereDate('created_at', '<=', $toDate);
                        }

                        $accountTransactions = $query->get()->toArray();
                        $transactions = array_merge($transactions, $accountTransactions);
                    }

                    // If the account has child accounts, recursively gather their transactions
                    if ($account->accounts()->exists()) {
                        foreach ($account->accounts as $childAccount) {
                            $gatherTransactions($childAccount);
                        }
                    }
                };

                // Start gathering transactions from the specified account
                $gatherTransactions($account);

                // Prepare the final transactions with the required structure
                $finalTransactions = [];

                foreach ($transactions as $transaction) {
                    $arr = [
                        'created_at' => $transaction['created_at'],
                        'document_no' => $accountController->getDocumentNumber($transaction['transaction_through'], $transaction['source_id']),
                        'transaction_through' => $transaction['transaction_through'],
                        'description' => $transaction['description'],
                        'account_name' => $transaction['account']['code'] . ' - ' . $transaction['account']['name'],
                        'debit' => $transaction['type'] === 'debit' ? $transaction['amount'] : 0,
                        'credit' => $transaction['type'] === 'credit' ? $transaction['amount'] : 0,
                    ];

                    if (in_array($transaction['account']['account_type_id'], [1, 5, 6, 8])) {
                        // Asset, COGS, Operating Expenses, Non-Operating Expenses: Debit increases balance, Credit decreases it
                        $arr['balance'] = $arr['debit'] - $arr['credit'];
                    } else {
                        // Liability, Equity, Income, Non-Operating Income: Credit increases balance, Debit decreases it
                        $arr['balance'] = $arr['credit'] - $arr['debit'];
                    }

                    $finalTransactions[] = $arr;
                }

                return $finalTransactions ?? [];
            },
            'Account Transaction retrieved successfully.',
            'Account Transaction retrieval failed.'
        );
    }
}
