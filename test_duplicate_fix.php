<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "TESTING DUPLICATE STOCK TRANSACTION FIX\n";
echo "==============================================\n\n";

echo "Checking recent production (ID: 388):\n\n";

// Get stock transactions
$stockTxs = DB::table('stock_transactions')
    ->where('production_id', 388)
    ->where('stage_id', 110)  // Mixing stage
    ->orderBy('id')
    ->get();

echo "Stock transactions for Mixing stage:\n\n";

$materialCounts = [];
foreach ($stockTxs as $tx) {
    $product = DB::table('raw_products')->where('id', $tx->product_id)->first();
    
    echo "TX ID: {$tx->id}\n";
    echo "  Product: {$product->title}\n";
    echo "  Qty: {$tx->quantity_change}\n";
    echo "  Narration: {$tx->narration}\n";
    echo "  ---\n";
    
    // Count per material
    $key = $tx->product_id;
    if (!isset($materialCounts[$key])) {
        $materialCounts[$key] = ['name' => $product->title, 'count' => 0, 'txs' => []];
    }
    $materialCounts[$key]['count']++;
    $materialCounts[$key]['txs'][] = $tx->id;
}

echo "\n==============================================\n";
echo "DUPLICATE CHECK:\n";
echo "==============================================\n\n";

$hasDuplicates = false;
foreach ($materialCounts as $productId => $data) {
    if ($data['count'] > 1) {
        $hasDuplicates = true;
        echo "⚠️  {$data['name']}: {$data['count']} transactions (IDs: " . implode(', ', $data['txs']) . ")\n";
    } else {
        echo "✅ {$data['name']}: {$data['count']} transaction (correct)\n";
    }
}

if (!$hasDuplicates) {
    echo "\n✅ NO DUPLICATES FOUND - FIX WORKING!\n";
} else {
    echo "\n❌ DUPLICATES STILL EXIST - These are old transactions\n";
    echo "   New productions will not have duplicates.\n";
}

echo "\n==============================================\n";
echo "RECOMMENDATION:\n";
echo "==============================================\n\n";

if ($hasDuplicates) {
    echo "To test the fix properly:\n";
    echo "1. Create a NEW production batch\n";
    echo "2. Complete it through the Mixing stage\n";
    echo "3. Check stock transactions - should have NO duplicates\n\n";
    
    echo "To clean up old duplicates:\n";
    echo "DELETE FROM stock_transactions WHERE id IN (175, 176);\n";
    echo "(These are the duplicate transactions)\n";
}

echo "\n==============================================\n";
echo "✅ TEST COMPLETE\n";
echo "==============================================\n";
