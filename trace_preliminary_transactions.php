<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "TRACING PRELIMINARY EXPENSES TRANSACTIONS\n";
echo "==============================================\n\n";

// Get recent production-related transactions
$transactions = DB::table('account_transactions')
    ->where('account_id', 52)
    ->where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->orderBy('id', 'desc')
    ->limit(5)
    ->get();

echo "Recent Production Transactions using Preliminary Expenses:\n\n";

foreach ($transactions as $tx) {
    echo "Transaction ID: {$tx->id}\n";
    echo "Production ID: {$tx->source_id}\n";
    echo "Type: {$tx->type}\n";
    echo "Amount: {$tx->amount}\n";
    echo "Description: {$tx->description}\n";
    echo "Created: {$tx->created_at}\n";
    
    // Get production details
    $production = DB::table('productions')->where('id', $tx->source_id)->first();
    if ($production) {
        echo "Batch: {$production->batch_number}\n";
        echo "Status: {$production->status}\n";
    }
    
    echo "---\n\n";
}

// Check if there's a pattern
echo "==============================================\n";
echo "CHECKING FOR PATTERNS:\n";
echo "==============================================\n\n";

$totalTx = DB::table('account_transactions')
    ->where('account_id', 52)
    ->where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->count();

echo "Total production transactions: {$totalTx}\n\n";

// Check description patterns
$descriptions = DB::table('account_transactions')
    ->where('account_id', 52)
    ->where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->select('description')
    ->distinct()
    ->limit(10)
    ->get();

echo "Description patterns:\n";
foreach ($descriptions as $desc) {
    echo "   - " . substr($desc->description, 0, 80) . "\n";
}

echo "\n==============================================\n";
echo "HYPOTHESIS:\n";
echo "==============================================\n\n";

echo "Possible causes:\n";
echo "1. Old/legacy code still using account 52\n";
echo "2. Fallback mechanism when proper account not found\n";
echo "3. Helper function or trait using hardcoded account\n";
echo "4. Database trigger or stored procedure\n\n";

echo "Next step: Search for where these transactions are created\n";
echo "Look for: createAccountingEntry, AccountTransaction::create, etc.\n\n";

echo "==============================================\n";
echo "✅ TRACE COMPLETE\n";
echo "==============================================\n";
