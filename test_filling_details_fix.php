<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Http\Controllers\API\Manufacturing\ProductionController;
use Illuminate\Http\Request;

echo "==============================================\n";
echo "TESTING FILLING DETAILS FIX\n";
echo "==============================================\n\n";

// Test with production 387 (completed with filling)
echo "Testing Production 387 (Completed):\n";
echo "-----------------------------------\n\n";

$controller = new ProductionController();
$response = $controller->getFillingDetails(387);
$data = json_decode($response->getContent(), true);

echo "Response:\n";
echo json_encode($data, JSON_PRETTY_PRINT) . "\n\n";

// Test with production 386 (in progress, no filling yet)
echo "\n==============================================\n";
echo "Testing Production 386 (In Progress):\n";
echo "-----------------------------------\n\n";

$response2 = $controller->getFillingDetails(386);
$data2 = json_decode($response2->getContent(), true);

echo "Response:\n";
echo json_encode($data2, JSON_PRETTY_PRINT) . "\n\n";

echo "==============================================\n";
echo "VALIDATION:\n";
echo "==============================================\n\n";

if ($data['success']) {
    $details = $data['data'];
    echo "Production 387:\n";
    echo "  ✅ Success: true\n";
    echo "  Total Items Produced: {$details['total_items_produced']}\n";
    echo "  Total Filling Cost: {$details['total_filling_cost']}\n";
    echo "  Filling Details Count: " . count($details['filling_details']) . "\n\n";
    
    if (count($details['filling_details']) > 0) {
        echo "  First Detail:\n";
        $first = $details['filling_details'][0];
        echo "    - Packaging: {$first['packaging_item']['name']}\n";
        echo "    - Items Used: {$first['items_used']}\n";
        echo "    - Capacity Per Item: {$first['capacity_per_item']}\n";
        echo "    - Total Material: {$first['total_material_kg']} {$first['unit']}\n";
        echo "    - Total Cost: {$first['total_filling_cost']}\n";
    }
} else {
    echo "❌ Production 387 failed\n";
}

echo "\n";

if ($data2['success']) {
    $details2 = $data2['data'];
    echo "Production 386:\n";
    echo "  ✅ Success: true\n";
    echo "  Total Items Produced: {$details2['total_items_produced']}\n";
    echo "  Filling Details Count: " . count($details2['filling_details']) . "\n";
    echo "  (Expected 0 - production not at filling stage yet)\n";
} else {
    echo "❌ Production 386 failed\n";
}

echo "\n==============================================\n";
echo "✅ TEST COMPLETE\n";
echo "==============================================\n";
