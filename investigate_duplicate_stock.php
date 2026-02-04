<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "INVESTIGATING DUPLICATE STOCK MOVEMENTS\n";
echo "==============================================\n\n";

// Find a production with mixing stage
$production = DB::table('productions')
    ->where('status', 'In Progress')
    ->orWhere('status', 'Completed')
    ->orderBy('id', 'desc')
    ->first();

if (!$production) {
    echo "❌ No production found\n";
    exit;
}

echo "Production ID: {$production->id}\n";
echo "Batch: {$production->batch_number}\n";
echo "Status: {$production->status}\n\n";

// Get stock transactions for this production
$stockTxs = DB::table('stock_transactions')
    ->where('production_id', $production->id)
    ->orderBy('id')
    ->get();

echo "📊 STOCK TRANSACTIONS:\n\n";

$materialCounts = [];
foreach ($stockTxs as $tx) {
    $stage = DB::table('pipeline_stages')->where('id', $tx->stage_id)->first();
    $product = DB::table('raw_products')->where('id', $tx->product_id)->first();
    
    echo "TX ID: {$tx->id}\n";
    echo "  Stage: {$stage->name} (ID: {$tx->stage_id})\n";
    echo "  Product: " . ($product ? $product->title : 'NULL') . " (ID: {$tx->product_id})\n";
    echo "  Type: {$tx->stock_type}\n";
    echo "  Qty: {$tx->quantity_change}\n";
    echo "  Narration: {$tx->narration}\n";
    echo "  Created: {$tx->created_at}\n";
    
    // Track duplicates
    $key = "{$tx->stage_id}_{$tx->product_id}_{$tx->stock_type}";
    if (!isset($materialCounts[$key])) {
        $materialCounts[$key] = [];
    }
    $materialCounts[$key][] = $tx->id;
    
    echo "  ---\n";
}

echo "\n==============================================\n";
echo "DUPLICATE DETECTION:\n";
echo "==============================================\n\n";

$hasDuplicates = false;
foreach ($materialCounts as $key => $txIds) {
    if (count($txIds) > 1) {
        $hasDuplicates = true;
        list($stageId, $productId, $stockType) = explode('_', $key);
        $stage = DB::table('pipeline_stages')->where('id', $stageId)->first();
        $product = DB::table('raw_products')->where('id', $productId)->first();
        
        echo "⚠️  DUPLICATE FOUND:\n";
        echo "   Stage: {$stage->name}\n";
        echo "   Product: {$product->title}\n";
        echo "   Stock Type: {$stockType}\n";
        echo "   Transaction IDs: " . implode(', ', $txIds) . "\n";
        echo "   Count: " . count($txIds) . " times\n\n";
    }
}

if (!$hasDuplicates) {
    echo "✅ No duplicates found in this production\n";
}

echo "\n==============================================\n";
echo "✅ INVESTIGATION COMPLETE\n";
echo "==============================================\n";
