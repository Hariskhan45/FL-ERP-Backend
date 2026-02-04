<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\Expense;
use App\Models\Finance\ExpenseItem;
use Illuminate\Http\Request;

class ExpenseController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Expense::query()->with(['items'])->get();
        }, 'Expenses retrieved successfully.', 'Expenses retrieval failed.');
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
            $expense = new Expense();
            $expense->expense_code = generateCode('general_payment_voucher')['general_payment_voucher'];
            $expense->ref_no = $request->ref_no;
            $expense->payment_method = $request->payment_method;
            $expense->paid_to = $request->paid_to;
            $expense->paid_to_id = $request->paid_to_id;
            $expense->currency_id = $request->currency_id;
            $expense->description = $request->description;
            $expense->created_by = auth()->id();
            $expense->updated_by = auth()->id();
            $expense->save();
//            dd($expense);

            foreach ($request->items as $item) {

                $expenseItem = [
                    'expense_id' => $expense->id,
                    'account_id' => $item['account_id'],
                    'description' => $item['description'] ?? '',
                    'quantity' => $item['quantity'],
                    'amount' => $item['amount'],
                    'item_name' => $item['item_name'],
                    'sub_total' => $item['quantity'] * $item['amount'],
                    'tax_category_id' => $item['tax_category_id'],
                    'tax_rate' => $item['tax_rate'],
                    'tax_amount' => $item['tax_amount'],
                    'discount_type' => $item['discount_type'],
                    'discount_amount_rate' => $item['discount_amount_rate'],
                    'grand_total' => (($item['quantity'] * $item['amount']) + $item['tax_amount']) - ($item['discount_type'] == 'fixed' ? $item['discount_amount_rate'] : ($item['quantity'] * $item['amount']) * $item['discount_amount_rate'] / 100),
//                    'created_by' => auth()->id(),
//                    'updated_by' => auth()->id()
                ];

                $expenseItem = ExpenseItem::query()->create($expenseItem);

                $transactionData = [
                    'transaction_code' => generateCode('account_transaction')['account_transaction'],
                    'account_id' => $item['account_id'],
                    'type' => 'debit',
                    'source' => 'expense',
                    'source_id' => $expenseItem->id,
                    'amount' => $expenseItem->grand_total,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id()
                ];

                AccountTransaction::query()->create($transactionData);
            }
            return $expense;
        }, 'Expense created successfully.', 'Expense creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Expense $expense)
    {

    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Expense $expense)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Expense $expense)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Expense $expense)
    {
        //
    }
}
