<?php

namespace App\Traits;

use App\Models\Finance\Account;
use App\Models\Finance\AccountTransaction;
use Illuminate\Support\Facades\DB;

trait AccountTransactionTrait
{
    public function doAccountTransaction($account_id, $transactionType, $description, $amount, $transactionThrough, $sourceType, $sourceId, $transactionNo=null): void
    {
        // Create the transaction
        AccountTransaction::query()->create([
            'transaction_code' => generateCode('account_transaction')['account_transaction'],
            'account_id' => $account_id,
            'type' => $transactionType,
            'description' => $description,
            'amount' => $amount,
            'transaction_through' => $transactionThrough,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'transaction_no' => $transactionNo,
            'no_of_revision' => 0,
            'is_revised' => false,
        ]);

        // Update account totals and balance
        $this->updateAccountBalance($account_id, $transactionType, $amount);
    }

    /**
     * Update account total_debit, total_credit, and current_balance
     * Also updates all parent accounts recursively
     */
    private function updateAccountBalance($account_id, $transactionType, $amount): void
    {
        $account = Account::withoutGlobalScopes()->find($account_id);

        if (!$account) {
            return;
        }

        // Update total_debit or total_credit based on transaction type
        if ($transactionType === 'debit') {
            $account->total_debit += $amount;
        } else {
            $account->total_credit += $amount;
        }

        // Calculate current_balance based on account type
        // Accounts that increase on debit (Assets, Expenses): balance = opening + debit - credit
        // Accounts that increase on credit (Liabilities, Revenue, Equity): balance = opening + credit - debit
        if ($account->increase_on === 'debit') {
            $account->current_balance = $account->opening_balance + $account->total_debit - $account->total_credit;
        } else {
            $account->current_balance = $account->opening_balance + $account->total_credit - $account->total_debit;
        }

        $account->saveQuietly(); // Save without triggering events

        // ✅ RECURSIVELY UPDATE ALL PARENT ACCOUNTS
        if ($account->parent_id) {
            $this->updateAccountBalance($account->parent_id, $transactionType, $amount);
        }
    }
}
