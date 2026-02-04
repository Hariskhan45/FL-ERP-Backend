<?php

namespace App\Console\Commands;

use App\Models\Finance\Account;
use App\Models\Finance\AccountTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalculateAccountBalances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'accounts:recalculate-balances';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Recalculate total_debit, total_credit, and current_balance for all accounts';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting account balance recalculation...');

        // Get all accounts
        $accounts = Account::withoutGlobalScopes()->get();

        $progressBar = $this->output->createProgressBar($accounts->count());
        $progressBar->start();

        // STEP 1: Calculate leaf accounts (accounts with no children) from their direct transactions
        foreach ($accounts as $account) {
            // Calculate total debit and credit from direct transactions
            $totalDebit = AccountTransaction::withoutGlobalScopes()
                ->where('account_id', $account->id)
                ->where('type', 'debit')
                ->whereNull('deleted_at')
                ->sum('amount');

            $totalCredit = AccountTransaction::withoutGlobalScopes()
                ->where('account_id', $account->id)
                ->where('type', 'credit')
                ->whereNull('deleted_at')
                ->sum('amount');

            // Update totals from direct transactions only (will add children's totals later)
            $account->total_debit = $totalDebit;
            $account->total_credit = $totalCredit;

            $account->saveQuietly(); // Save without triggering events

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine();
        $this->info('Step 1: Direct transactions calculated.');

        // STEP 2: Recursively update parent accounts by summing children's totals
        $this->info('Step 2: Calculating parent account totals...');

        // Get accounts that have children (i.e., accounts that are referenced as parent_id)
        $parentAccountIds = Account::withoutGlobalScopes()
            ->whereNotNull('parent_id')
            ->distinct()
            ->pluck('parent_id');

        $parentAccounts = Account::withoutGlobalScopes()
            ->whereIn('id', $parentAccountIds)
            ->get();

        $parentProgressBar = $this->output->createProgressBar($parentAccounts->count());
        $parentProgressBar->start();

        foreach ($parentAccounts as $parentAccount) {
            $this->calculateParentTotals($parentAccount);
            $parentProgressBar->advance();
        }

        $parentProgressBar->finish();
        $this->newLine();

        // STEP 3: Calculate current_balance for all accounts
        $this->info('Step 3: Calculating current balances...');
        $balanceProgressBar = $this->output->createProgressBar($accounts->count());
        $balanceProgressBar->start();

        foreach ($accounts as $account) {
            $account->refresh(); // Reload to get updated totals

            // Calculate current_balance based on account type
            if ($account->increase_on === 'debit') {
                $account->current_balance = $account->opening_balance + $account->total_debit - $account->total_credit;
            } else {
                $account->current_balance = $account->opening_balance + $account->total_credit - $account->total_debit;
            }

            $account->saveQuietly();
            $balanceProgressBar->advance();
        }

        $balanceProgressBar->finish();
        $this->newLine();

        $this->info('Account balances recalculated successfully!');
        $this->info("Total accounts processed: {$accounts->count()}");
        $this->info("Parent accounts updated: {$parentAccounts->count()}");

        return Command::SUCCESS;
    }

    /**
     * Recursively calculate parent account totals by summing children
     */
    private function calculateParentTotals($account): void
    {
        // Get direct children
        $children = Account::withoutGlobalScopes()
            ->where('parent_id', $account->id)
            ->get();

        // Sum children's totals
        $childrenDebit = $children->sum('total_debit');
        $childrenCredit = $children->sum('total_credit');

        // Add children's totals to parent's direct transaction totals
        $account->total_debit += $childrenDebit;
        $account->total_credit += $childrenCredit;

        $account->saveQuietly();
    }
}
