<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Workflow;
use App\Models\Manufacturing\Production;
use Illuminate\Support\Facades\DB;

echo "==============================================\n";
echo "DEBUGGING FILLING DETAILS FOR PRODUCTION 386\n";
echo "==============================================\n\n";

$production = Production::find(386);
if (!$production) {
    echo "❌ Production 386 not found\n";
    exit;
}

echo "Production: {$production->batch_number}\n";
echo "Status: {$production->status}\n\n";

// Check workflows
echo "📋 WORKFLOWS:\n\n";
$workflows = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->where('source_id', 386)
    ->with('pipelineStage')
    ->get();

echo "Total workflows: " . $workflows->count() . "\n\n";

foreach ($workflows as $workflow) {
    echo "Workflow ID: {$workflow->id}\n";
    echo "  Stage: {$workflow->pipelineStage->name}\n";
    echo "  Is Filling Stage: " . ($workflow->pipelineStage->is_filling_stage ? 'YES' : 'NO') . "\n";
    echo "  Status: {$workflow->status}\n";
    
    // Check if fillingDetails relationship exists
    try {
        $fillingDetails = $workflow->fillingDetails;
        echo "  Filling Details Count: " . ($fillingDetails ? $fillingDetails->count() : 0) . "\n";
    } catch (\Exception $e) {
        echo "  ⚠️  fillingDetails relationship error: " . $e->getMessage() . "\n";
    }
    
    echo "  ---\n";
}

// Check for filling_details table
echo "\n📊 CHECKING FILLING_DETAILS TABLE:\n\n";

try {
    $fillingDetailsRecords = DB::table('filling_details')
        ->where('production_id', 386)
        ->get();
    
    echo "Records in filling_details table: " . $fillingDetailsRecords->count() . "\n";
    
    if ($fillingDetailsRecords->count() > 0) {
        foreach ($fillingDetailsRecords as $record) {
            echo "\n  Record ID: {$record->id}\n";
            print_r($record);
        }
    }
} catch (\Exception $e) {
    echo "⚠️  filling_details table error: " . $e->getMessage() . "\n";
}

// Check item_consumed for filling stage
echo "\n📦 CHECKING ITEM_CONSUMED FOR FILLING:\n\n";

$fillingWorkflow = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
    ->where('source_id', 386)
    ->whereHas('pipelineStage', function($q) {
        $q->where('is_filling_stage', true);
    })
    ->first();

if ($fillingWorkflow) {
    echo "Filling Workflow ID: {$fillingWorkflow->id}\n";
    echo "Stage: {$fillingWorkflow->pipelineStage->name}\n\n";
    
    $consumed = DB::table('item_consumed')
        ->where('workflow_id', $fillingWorkflow->id)
        ->get();
    
    echo "Items consumed: " . $consumed->count() . "\n\n";
    
    foreach ($consumed as $item) {
        echo "  Material ID: {$item->material_id}\n";
        echo "  Consumed Qty: {$item->consumed_quantity}\n";
        echo "  Unit: {$item->unit}\n";
        echo "  Is Formula Item: " . ($item->is_formula_item ? 'YES' : 'NO') . "\n";
        echo "  ---\n";
    }
} else {
    echo "❌ No filling workflow found\n";
}

echo "\n==============================================\n";
echo "ANALYSIS:\n";
echo "==============================================\n\n";

echo "The API expects a 'fillingDetails' relationship on Workflow model.\n";
echo "This relationship should link to a table that stores:\n";
echo "  - packaging_item_id\n";
echo "  - capacity_per_item\n";
echo "  - items_used\n";
echo "  - total_material_kg\n";
echo "  - costs, etc.\n\n";

echo "Current data is in 'item_consumed' table, not 'filling_details'.\n";
echo "The API needs to be updated to use 'item_consumed' data instead.\n\n";

echo "==============================================\n";
echo "✅ DEBUG COMPLETE\n";
echo "==============================================\n";
