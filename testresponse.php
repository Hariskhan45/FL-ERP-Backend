<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\FillingItem;
use App\Models\ItemConsumed;
use App\Models\PipelineStage;
use App\Models\StockTransaction;
use App\Models\Warehouse\ProductStock;
use App\Models\Workflow;
use App\Models\WorkflowFillingDetail;
use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "FINISH GOODS REPORT - DATABASE VERIFICATION\n";
echo "==============================================\n\n";

// Get the production batch
$batchNumber = 'BATCH-20251110-0003';
$production = Production::where('batch_number', $batchNumber)->first();

if (!$production) {
    echo "❌ Production batch not found: {$batchNumber}\n";
    exit;
}

echo "✅ Production Found\n";
echo "   ID: {$production->id}\n";
echo "   Batch: {$production->batch_number}\n";
echo "   Status: {$production->status}\n";
echo "   Produced Quantity (no_of_quantity): {$production->no_of_quantity}\n";
echo "   Batch Size: {$production->batch_size}\n\n";

echo "==============================================\n";
echo "1. CHECKING USED IN PRODUCTION\n";
echo "==============================================\n";

// Check if this production's output was used in other productions
$usedInProduction = ItemConsumed::where('material_id', $production->id)
    ->where('is_formula_item', false)
    ->get();

echo "Query: ItemConsumed WHERE material_id = {$production->id} AND is_formula_item = false\n";
echo "Count: " . $usedInProduction->count() . "\n";

if ($usedInProduction->count() > 0) {
    echo "\n📦 Items Consumed:\n";
    foreach ($usedInProduction as $item) {
        echo "   - ID: {$item->id}\n";
        echo "     Production ID: {$item->production_id}\n";
        echo "     Material ID: {$item->material_id}\n";
        echo "     Consumed Quantity: {$item->consumed_quantity}\n";
        echo "     Unit: {$item->unit}\n";
        echo "     Is Formula Item: " . ($item->is_formula_item ? 'true' : 'false') . "\n";
        echo "     Consumed At: {$item->consumed_at}\n\n";
    }
    $totalUsedInProduction = $usedInProduction->sum('consumed_quantity');
    echo "   TOTAL USED IN PRODUCTION: {$totalUsedInProduction}\n\n";
} else {
    echo "   ℹ️  No records found - This production output was NOT used in other productions\n\n";
}

echo "==============================================\n";
echo "2. CHECKING FILLED QUANTITY\n";
echo "==============================================\n";

// Check stock transactions for filled/sold quantity
$stockTransactions = StockTransaction::where('production_id', $production->id)
    ->where('stock_type', 'finished_good')
    ->get();

echo "Query: StockTransaction WHERE production_id = {$production->id} AND stock_type = 'finished_good'\n";
echo "Count: " . $stockTransactions->count() . "\n\n";

if ($stockTransactions->count() > 0) {
    echo "📊 Stock Transactions:\n";
    foreach ($stockTransactions as $trans) {
        $direction = $trans->quantity_change > 0 ? '➕ ADDED' : '➖ REMOVED';
        echo "   {$direction}\n";
        echo "   - ID: {$trans->id}\n";
        echo "     Quantity Change: {$trans->quantity_change}\n";
        echo "     Stock Type: {$trans->stock_type}\n";
        echo "     Transaction Date: {$trans->transaction_date}\n";
        echo "     Narration: {$trans->narration}\n\n";
    }
    
    $totalAdded = $stockTransactions->where('quantity_change', '>', 0)->sum('quantity_change');
    $totalRemoved = abs($stockTransactions->where('quantity_change', '<', 0)->sum('quantity_change'));
    
    echo "   TOTAL ADDED (Produced): {$totalAdded}\n";
    echo "   TOTAL REMOVED (Filled/Sold): {$totalRemoved}\n\n";
} else {
    echo "   ℹ️  No stock transactions found\n\n";
}

echo "==============================================\n";
echo "3. CHECKING PRODUCT STOCK\n";
echo "==============================================\n";

$productStocks = ProductStock::where('production_id', $production->id)
    ->where('stock_type', 'finish_goods')
    ->get();

echo "Query: ProductStock WHERE production_id = {$production->id} AND stock_type = 'finish_goods'\n";
echo "Count: " . $productStocks->count() . "\n\n";

if ($productStocks->count() > 0) {
    echo "📦 Product Stock Records:\n";
    foreach ($productStocks as $stock) {
        echo "   - ID: {$stock->id}\n";
        echo "     Batch Number: {$stock->batch_number}\n";
        echo "     Quantity: {$stock->quantity}\n";
        echo "     Stock Type: {$stock->stock_type}\n";
        echo "     Stock Status: {$stock->stock_status}\n";
        echo "     Created At: {$stock->created_at}\n\n";
    }
    
    $totalStockQty = $productStocks->sum('quantity');
    echo "   TOTAL STOCK QUANTITY: {$totalStockQty}\n\n";
} else {
    echo "   ℹ️  No product stock records found\n\n";
}

echo "==============================================\n";
echo "4. ALTERNATIVE CHECK - ItemConsumed by Production\n";
echo "==============================================\n";

// Check if materials from THIS production were consumed
$itemsConsumedFromThisProduction = ItemConsumed::where('production_id', $production->id)
    ->get();

echo "Query: ItemConsumed WHERE production_id = {$production->id} (materials consumed IN this production)\n";
echo "Count: " . $itemsConsumedFromThisProduction->count() . "\n\n";

if ($itemsConsumedFromThisProduction->count() > 0) {
    echo "📦 Materials Consumed IN This Production:\n";
    foreach ($itemsConsumedFromThisProduction as $item) {
        echo "   - Material ID: {$item->material_id}\n";
        echo "     Consumed Quantity: {$item->consumed_quantity}\n";
        echo "     Unit: {$item->unit}\n";
        echo "     Is Formula Item: " . ($item->is_formula_item ? 'true' : 'false') . "\n\n";
    }
}

echo "==============================================\n";
echo "5. CHECKING IF THIS IS A FORMULATION\n";
echo "==============================================\n";

echo "Formula ID: " . ($production->formula_id ?? 'NULL') . "\n";
echo "Product Assembly ID: " . ($production->product_assembly_id ?? 'NULL') . "\n";

if ($production->formulation) {
    echo "Formulation Name: {$production->formulation->formula_name}\n";
    echo "Consider as Raw Product: " . ($production->formulation->consider_as_raw_product ? 'YES' : 'NO') . "\n";
}

echo "\n==============================================\n";
echo "6. FINAL CALCULATION SUMMARY\n";
echo "==============================================\n";

$usedInProductionTotal = ItemConsumed::where('material_id', $production->id)
    ->where('is_formula_item', false)
    ->sum('consumed_quantity');

$filledQuantityTotal = abs(StockTransaction::where('production_id', $production->id)
    ->where('stock_type', 'finished_good')
    ->where('quantity_change', '<', 0)
    ->sum('quantity_change'));

$totalUsedOrFilled = $usedInProductionTotal + $filledQuantityTotal;
$remainingQty = max(0, $production->no_of_quantity - $totalUsedOrFilled);

echo "📊 CALCULATIONS:\n";
echo "   Total Produced: {$production->no_of_quantity}\n";
echo "   Used in Production: {$usedInProductionTotal}\n";
echo "   Filled Quantity: {$filledQuantityTotal}\n";
echo "   ─────────────────────────────────\n";
echo "   Total Used/Filled: {$totalUsedOrFilled}\n";
echo "   Remaining Qty: {$remainingQty}\n\n";

echo "==============================================\n";
echo "7. CHECKING PRODUCED_GOODS STOCK TYPE\n";
echo "==============================================\n";

$producedGoodsStock = ProductStock::where('production_id', $production->id)
    ->where('stock_type', 'produced_goods')
    ->get();

echo "Query: ProductStock WHERE production_id = {$production->id} AND stock_type = 'produced_goods'\n";
echo "Count: " . $producedGoodsStock->count() . "\n\n";

if ($producedGoodsStock->count() > 0) {
    echo "📦 Produced Goods Stock:\n";
    foreach ($producedGoodsStock as $stock) {
        echo "   - Raw Product ID: {$stock->raw_product_id}\n";
        echo "     Quantity: {$stock->quantity}\n";
        echo "     Stock Type: {$stock->stock_type}\n\n";
    }
}

echo "==============================================\n";
echo "8. CHECKING FILLING_ITEMS TABLE\n";
echo "==============================================\n";

$fillingItems = FillingItem::where('production_id', $production->id)->get();

echo "Query: FillingItem WHERE production_id = {$production->id}\n";
echo "Count: " . $fillingItems->count() . "\n\n";

if ($fillingItems->count() > 0) {
    echo "📦 Filling Items:\n";
    $totalFilledQty = 0;
    foreach ($fillingItems as $item) {
        echo "   - ID: {$item->id}\n";
        echo "     Raw Product ID: {$item->raw_product_id}\n";
        echo "     Quantity: {$item->quantity}\n";
        echo "     Batch Number: {$item->batch_number}\n";
        echo "     Created At: {$item->created_at}\n\n";
        $totalFilledQty += $item->quantity;
    }
    echo "   TOTAL FILLED QUANTITY: {$totalFilledQty}\n\n";
} else {
    echo "   ℹ️  No filling items found\n\n";
}

echo "==============================================\n";
echo "9. CHECKING WORKFLOW_FILLING_DETAILS TABLE (KEY!)\n";
echo "==============================================\n";

$workflows = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->where('source_id', $production->id)
    ->get();

echo "Query: Workflow WHERE source_type = 'App\\Models\\Manufacturing\\Production' AND source_id = {$production->id}\n";
echo "Workflows Found: " . $workflows->count() . "\n\n";

if ($workflows->count() > 0) {
    foreach ($workflows as $workflow) {
        echo "📊 Workflow ID: {$workflow->id}\n";
        echo "   Stage: {$workflow->pipeline_stage_id}\n";
        echo "   Status: {$workflow->status}\n";
        
        $fillingDetails = WorkflowFillingDetail::where('workflow_id', $workflow->id)->get();
        echo "   Filling Details Count: " . $fillingDetails->count() . "\n";
        
        if ($fillingDetails->count() > 0) {
            foreach ($fillingDetails as $detail) {
                echo "   ✅ Filling Detail ID: {$detail->id}\n";
                echo "      Packaging Item ID: {$detail->packaging_item_id}\n";
                echo "      Items Used: {$detail->items_used}\n";
                echo "      Total Material KG: {$detail->total_material_kg} ⭐\n";
                echo "      Total Filling Cost: {$detail->total_filling_cost}\n\n";
            }
        } else {
            echo "   ℹ️  No filling details for this workflow\n\n";
        }
    }
    
    // Calculate total filled quantity using the same query as the report
    $totalFilledFromWorkflow = WorkflowFillingDetail::whereHas('workflow', function($q) use ($production) {
            $q->where('source_type', 'App\\Models\\Manufacturing\\Production')
              ->where('source_id', $production->id);
        })
        ->sum('total_material_kg');
    
    echo "   🎯 TOTAL FILLED QUANTITY (from workflow_filling_details): {$totalFilledFromWorkflow}\n\n";
} else {
    echo "   ℹ️  No workflows found for this production\n\n";
}

echo "==============================================\n";
echo "10. CHECKING FILLING STAGE CONSUMED ITEMS\n";
echo "==============================================\n";

// Get the filling stage workflow
$fillingWorkflow = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->where('source_id', $production->id)
    ->whereHas('pipelineStage', function($q) {
        $q->where('is_filling_stage', true);
    })
    ->first();

if ($fillingWorkflow) {
    echo "✅ Filling Workflow Found: ID {$fillingWorkflow->id}\n";
    echo "   Stage ID: {$fillingWorkflow->pipeline_stage_id}\n";
    echo "   Status: {$fillingWorkflow->status}\n\n";
    
    // Get packaging materials consumed in filling stage
    $fillingMaterials = \App\Models\ItemConsumed::where('production_id', $production->id)
        ->where('workflow_id', $fillingWorkflow->id)
        ->where('is_formula_item', false)
        ->get();
    
    echo "📦 Packaging Materials Consumed in Filling:\n";
    $totalPackagingQty = 0;
    foreach ($fillingMaterials as $item) {
        echo "   - Material ID: {$item->material_id}\n";
        echo "     Consumed Quantity: {$item->consumed_quantity} {$item->unit}\n";
        echo "     Is Formula Item: " . ($item->is_formula_item ? 'true' : 'false') . "\n\n";
        $totalPackagingQty += $item->consumed_quantity;
    }
    echo "   🎯 TOTAL PACKAGING CONSUMED: {$totalPackagingQty}\n\n";
} else {
    echo "   ℹ️  No filling workflow found\n\n";
}

echo "==============================================\n";
echo "11. FINAL CALCULATION WITH CORRECT LOGIC\n";
echo "==============================================\n";

$usedInProductionTotal = \App\Models\ItemConsumed::where('material_id', $production->id)
    ->where('is_formula_item', false)
    ->sum('consumed_quantity');

// Get filled quantity from packaging materials consumed in filling stage
$filledQuantityTotal = 0;
if ($fillingWorkflow) {
    $filledQuantityTotal = \App\Models\ItemConsumed::where('production_id', $production->id)
        ->where('workflow_id', $fillingWorkflow->id)
        ->where('is_formula_item', false)
        ->sum('consumed_quantity');
}

$totalUsedOrFilled = $usedInProductionTotal + $filledQuantityTotal;
$remainingQty = max(0, $production->no_of_quantity - $totalUsedOrFilled);

echo "📊 CORRECT CALCULATIONS:\n";
echo "   Total Produced: {$production->no_of_quantity}\n";
echo "   Used in Production: {$usedInProductionTotal}\n";
echo "   Filled Quantity (from packaging): {$filledQuantityTotal} ⭐\n";
echo "   ─────────────────────────────────\n";
echo "   Total Used/Filled: {$totalUsedOrFilled}\n";
echo "   Remaining Qty: {$remainingQty}\n\n";

echo "==============================================\n";
echo "✅ VERIFICATION COMPLETE\n";
echo "==============================================\n";
