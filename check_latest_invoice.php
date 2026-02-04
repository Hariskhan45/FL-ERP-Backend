<?php
require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

// Get the latest sale invoice
$latestInvoice = DB::table('sale_invoices')
    ->orderBy('id', 'desc')
    ->first();

if (!$latestInvoice) {
    echo "No invoices found.\n";
    exit;
}

echo "Latest Sale Invoice:\n";
echo str_repeat("=", 100) . "\n";
echo "Invoice Code: " . $latestInvoice->sale_invoice_code . "\n";
echo "Invoice ID: " . $latestInvoice->id . "\n";
echo "Total Amount: " . $latestInvoice->total_amount . "\n";
echo "Created: " . $latestInvoice->created_at . "\n";
echo str_repeat("=", 100) . "\n\n";

// Get journal entries for this invoice
$transactions = DB::table('account_transactions')
    ->join('accounts', 'account_transactions.account_id', '=', 'accounts.id')
    ->where('account_transactions.source_type', 'App\Models\Sale\SaleInvoice')
    ->where('account_transactions.source_id', $latestInvoice->id)
    ->orderBy('account_transactions.id')
    ->select(
        'accounts.name as account_name',
        'accounts.code as account_code',
        'account_transactions.type',
        'account_transactions.amount',
        'account_transactions.description'
    )
    ->get();

echo "Journal Entries for " . $latestInvoice->sale_invoice_code . ":\n";
echo str_repeat("=", 100) . "\n";
printf("%-40s %-15s %-10s %-15s %s\n", "Account Name", "Account Code", "Type", "Amount", "Description");
echo str_repeat("=", 100) . "\n";

foreach ($transactions as $t) {
    printf("%-40s %-15s %-10s %-15.2f %s\n",
        substr($t->account_name, 0, 40),
        $t->account_code,
        strtoupper($t->type),
        $t->amount,
        substr($t->description, 0, 50)
    );
}

echo str_repeat("=", 100) . "\n";

// Calculate totals
$totalDebit = $transactions->where('type', 'debit')->sum('amount');
$totalCredit = $transactions->where('type', 'credit')->sum('amount');

echo "\nSummary:\n";
echo "Total Debits:  " . number_format($totalDebit, 2) . "\n";
echo "Total Credits: " . number_format($totalCredit, 2) . "\n";
echo "Difference:    " . number_format($totalDebit - $totalCredit, 2) . " (should be 0.00)\n";

// Check if balanced
if (abs($totalDebit - $totalCredit) < 0.01) {
    echo "\n✅ Journal entries are BALANCED!\n";
} else {
    echo "\n❌ WARNING: Journal entries are NOT balanced!\n";
}

// Check specific accounts
echo "\n\nAccount Verification:\n";
echo str_repeat("=", 100) . "\n";

$cogsAccount = $transactions->where('account_code', '521200')->first();
if ($cogsAccount) {
    echo "✅ COGS entry found in account 521200 (Cost of Goods - Sold): " . number_format($cogsAccount->amount, 2) . "\n";
} else {
    echo "❌ No COGS entry in account 521200 (Cost of Goods - Sold)\n";
}

$rawMaterialCGS = $transactions->where('account_code', '521100')->first();
if ($rawMaterialCGS) {
    echo "❌ WARNING: Entry found in account 521100 (Raw Material-CGS): " . number_format($rawMaterialCGS->amount, 2) . "\n";
    echo "   This should NOT be used for Finished Goods sales!\n";
} else {
    echo "✅ No entry in account 521100 (Raw Material-CGS) - Correct for Finished Goods!\n";
}
