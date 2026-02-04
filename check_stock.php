<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$stock = DB::table('product_stocks')
    ->where('stock_type', 'finish_goods')
    ->where('quantity', '>', 0)
    ->select('id', 'product_assembly_id', 'batch_number', 'quantity', 'production_id')
    ->limit(10)
    ->get();

echo "Available Finished Goods Stock:\n";
echo str_repeat("=", 100) . "\n";

if ($stock->count() > 0) {
    printf("%-10s %-15s %-25s %10s\n", "Assy ID", "Production ID", "Batch", "Quantity");
    echo str_repeat("-", 100) . "\n";
    foreach ($stock as $s) {
        printf("%-10d %-15s %-25s %10.2f\n",
            $s->product_assembly_id,
            $s->production_id ?? 'N/A',
            $s->batch_number,
            $s->quantity
        );
    }
    echo str_repeat("=", 100) . "\n";
    echo "\n✅ Use one of these product_assembly_id values when creating your quotation.\n";
    echo "The quotation will only show up if there's stock available!\n";
} else {
    echo "❌ No finished goods stock available!\n";
    echo "You need to complete Production → Filling first to create finished goods.\n";
}
