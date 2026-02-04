<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "SEARCHING FOR 'Preliminary Expenses' ACCOUNT\n";
echo "==============================================\n\n";

// Search by name
$accounts = DB::table('accounts')
    ->where('name', 'like', '%Preliminary%')
    ->orWhere('name', 'like', '%preliminary%')
    ->get();

if ($accounts->count() > 0) {
    echo "Found accounts:\n";
    foreach ($accounts as $account) {
        echo "   ID: {$account->id}\n";
        echo "   Name: {$account->name}\n";
        echo "   Code: {$account->code}\n";
        echo "   Type: " . ($account->account_type ?? 'N/A') . "\n";
        echo "   Balance: " . ($account->balance ?? 'N/A') . "\n";
        
        // Check if used in settings
        $inSettings = DB::table('settings')
            ->where('value', $account->id)
            ->orWhere('value', (string)$account->id)
            ->get();
        
        if ($inSettings->count() > 0) {
            echo "   ⚠️  CONFIGURED IN SETTINGS:\n";
            foreach ($inSettings as $setting) {
                echo "      - {$setting->key} ({$setting->group})\n";
            }
        }
        
        // Check recent transactions
        $txCount = DB::table('account_transactions')
            ->where('account_id', $account->id)
            ->count();
        echo "   Transactions: {$txCount}\n";
        
        // Check production-related
        $prodTxCount = DB::table('account_transactions')
            ->where('account_id', $account->id)
            ->where(function($q) {
                $q->where('reference_type', 'like', '%Production%')
                  ->orWhere('description', 'like', '%production%');
            })
            ->count();
        
        if ($prodTxCount > 0) {
            echo "   ⚠️  PRODUCTION TRANSACTIONS: {$prodTxCount}\n";
        }
    }
} else {
    echo "❌ No accounts found with 'Preliminary' in name\n\n";
    
    // Try searching by code
    echo "Searching by code '123100'...\n";
    $byCode = DB::table('accounts')
        ->where('code', '123100')
        ->orWhere('code', 'like', '%123100%')
        ->get();
    
    if ($byCode->count() > 0) {
        foreach ($byCode as $account) {
            echo "\n   ID: {$account->id}\n";
            echo "   Name: {$account->name}\n";
            echo "   Code: {$account->code}\n";
        }
    }
}

echo "\n\n==============================================\n";
echo "CHECKING ALL MANUFACTURING SETTINGS:\n";
echo "==============================================\n\n";

$mfgSettings = DB::table('settings')
    ->where('group', 'manufacturing')
    ->orWhere('group', 'inventory')
    ->get();

foreach ($mfgSettings as $setting) {
    echo "{$setting->key} = {$setting->value}\n";
    
    // Get account name
    if (is_numeric($setting->value)) {
        $account = DB::table('accounts')->where('id', $setting->value)->first();
        if ($account) {
            echo "   → {$account->name} (Code: {$account->code})\n";
        }
    }
}

echo "\n==============================================\n";
echo "✅ SEARCH COMPLETE\n";
echo "==============================================\n";
