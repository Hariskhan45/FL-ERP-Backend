<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "INVESTIGATING ACCOUNT 123100 (Preliminary Expenses)\n";
echo "==============================================\n\n";

// Get account details
$account = DB::table('accounts')->where('id', 123100)->first();

if (!$account) {
    echo "❌ Account 123100 not found\n";
    exit;
}

echo "📋 ACCOUNT DETAILS:\n";
echo "   ID: {$account->id}\n";
echo "   Name: {$account->name}\n";
echo "   Code: {$account->code}\n";
echo "   Type: {$account->account_type}\n";
echo "   Balance: {$account->balance}\n\n";

// Find where this account is configured
echo "🔍 CHECKING CONFIGURATION SETTINGS:\n\n";

$configs = DB::table('settings')
    ->where('value', 123100)
    ->orWhere('value', '123100')
    ->get();

if ($configs->count() > 0) {
    echo "Found in settings:\n";
    foreach ($configs as $config) {
        echo "   - Key: {$config->key}\n";
        echo "     Value: {$config->value}\n";
        echo "     Group: {$config->group}\n\n";
    }
} else {
    echo "   ❌ Not found in settings table\n\n";
}

// Check account transactions
echo "📊 RECENT TRANSACTIONS:\n\n";

$transactions = DB::table('account_transactions')
    ->where('account_id', 123100)
    ->orderBy('created_at', 'desc')
    ->limit(10)
    ->get();

if ($transactions->count() > 0) {
    echo "Last 10 transactions:\n";
    foreach ($transactions as $tx) {
        echo "\n   Transaction ID: {$tx->id}\n";
        echo "   Date: {$tx->transaction_date}\n";
        echo "   Debit: {$tx->debit}\n";
        echo "   Credit: {$tx->credit}\n";
        echo "   Description: {$tx->description}\n";
        echo "   Reference: {$tx->reference_type} #{$tx->reference_id}\n";
    }
} else {
    echo "   No transactions found\n";
}

// Check if it's used in production accounting
echo "\n\n==============================================\n";
echo "CHECKING PRODUCTION-RELATED USAGE:\n";
echo "==============================================\n\n";

// Check for production-related transactions
$productionTxs = DB::table('account_transactions')
    ->where('account_id', 123100)
    ->where('reference_type', 'like', '%Production%')
    ->get();

if ($productionTxs->count() > 0) {
    echo "⚠️  FOUND {$productionTxs->count()} PRODUCTION-RELATED TRANSACTIONS!\n\n";
    foreach ($productionTxs as $tx) {
        echo "   - TX ID: {$tx->id}, Production: {$tx->reference_id}, Amount: {$tx->debit}\n";
    }
} else {
    echo "✅ No production-related transactions found\n";
}

echo "\n\n==============================================\n";
echo "LIKELY CAUSE:\n";
echo "==============================================\n\n";

echo "The account is probably configured in one of these settings:\n";
echo "1. 'produced_goods_account_id' (manufacturing)\n";
echo "2. 'finish_goods_account_id' (manufacturing)\n";
echo "3. 'raw_material_stock_accounting_id' (inventory)\n";
echo "4. 'work_in_progress_account_id' (manufacturing)\n\n";

echo "Let me check all manufacturing-related settings...\n\n";

$mfgSettings = DB::table('settings')
    ->where('group', 'manufacturing')
    ->orWhere('group', 'inventory')
    ->get();

echo "Manufacturing & Inventory Settings:\n";
foreach ($mfgSettings as $setting) {
    $highlight = ($setting->value == 123100) ? " ⚠️  <-- THIS IS THE PROBLEM!" : "";
    echo "   {$setting->key} = {$setting->value}{$highlight}\n";
}

echo "\n==============================================\n";
echo "✅ INVESTIGATION COMPLETE\n";
echo "==============================================\n";
