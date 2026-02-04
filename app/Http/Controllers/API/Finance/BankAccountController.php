<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\BankAccount;
use App\Models\Sale\Customer;
use App\Models\Workspace\Company;
use Illuminate\Http\Request;

class BankAccountController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                $bankAccounts = BankAccount::query()
                    ->with(['bank', 'currency'])
                    ->company()
                    ->get();
                foreach ($bankAccounts as $bankAccount) {
                    $bankAccount->company = Company::query()->find($bankAccount->account_of_id);
                    $bankAccount->account = Account::query()->find($bankAccount->account_id);
                }

                return $bankAccounts;
            },
            'Bank accounts retrieved successfully.',
            'Bank accounts retrieval failed.'
        );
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
            $bankAccount = new BankAccount();
            $bankAccount->bank_id = $request->bank_id;
            $bankAccount->currency_id = $request->currency_id;
            $bankAccount->account_name = $request->account_name;
            $bankAccount->account_number = $request->account_number;
            $bankAccount->iban = $request->iban;
            $bankAccount->swift_code = $request->swift_code;
            $bankAccount->account_of = $request->account_of;
            $bankAccount->opening_balance = $request->opening_balance;
            $bankAccount->account_of_id = auth()->user()->company_id;
            $bankAccount->save();

            if ($request->account_of == 3) {
                $accounts = Account::query()
                    ->where('code', '111200')
                    ->where('name', 'Bank')
                    ->where('account_type_id', 1)
                    ->first();
                $lastChild = $accounts->children()->orderBy('code', 'desc')->first();


                $account = new Account();
                $account->code = $lastChild ? $lastChild->code + 10 : 111210;
                $account->parent_id = $accounts->id;
                $account->name = $bankAccount->bank->name . '-' . $request->account_number;
                $account->account_type_id = 1;
                $account->save();

                $bankAccount->update(['account_id' => $account->id]);

                if($request->opening_balance>0) {
                    $this->doAccountTransaction(
                        $account->id,
                        'debit',
                        'Opening balance for bank account name '.$bankAccount->account_name .' at bank '. $bankAccount->bank->name . '-' . $bankAccount->account_number,
                        $request->opening_balance,
                        'bank_account',
                        BankAccount::class,
                        $bankAccount->id
                    );
                }
            }

            return $bankAccount;
        }, 'Bank account created successfully.', 'Bank account creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(BankAccount $bankAccount)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BankAccount $bankAccount)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, BankAccount $bankAccount)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BankAccount $bankAccount)
    {
        //
    }

    public function getBankAccountsByCustomer(Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {
            $bankAccounts = BankAccount::query()
                ->with(['bank', 'currency'])
                ->where('account_of_id', $customer->id)
                ->customer()
                ->get();
            return $bankAccounts;
        }, 'Bank accounts retrieved successfully.', 'Bank accounts retrieval failed.');
    }
}
