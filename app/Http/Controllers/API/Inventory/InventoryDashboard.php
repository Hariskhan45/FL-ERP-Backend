<?php

namespace App\Http\Controllers\API\Inventory;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\Filling;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\GoodReceiveNoteVendorBill;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use App\Models\Warehouse\ProductStock;
use Illuminate\Http\Request;

class InventoryDashboard extends BaseAPIController
{
    public function getStatistics(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $totalRawProducts = RawProduct::query()->count();
                $outStockRawProducts = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('quantity', '<=', 0)
                    ->count();

                // Retrieve in-stock raw products
                $inStockRawProductsData = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('quantity', '>', 0)
                    ->get();

                $finishGoodStockIn = ProductStock::query()
                    ->where('stock_type', 'finish_good')
                    ->where('quantity', '>', 0)
                    ->distinct('raw_product_id')
                    ->count();

                // Initialize variables to calculate totals
                $valueOfInStock = 0;
                $inStockRawProductsCount = 0;
                $totalInStockQuantity = 0;

                // Calculate value and quantity of in-stock raw products
                foreach ($inStockRawProductsData as $inStockRawProduct) {
                    $inStockRawProductsCount++;
                    
                    // Use opening_stock_unit_balance as the valuated_unit_price accessor returns 0
                    $unitPrice = $inStockRawProduct->product->opening_stock_unit_balance ?? 
                                $inStockRawProduct->product->value_per_unit ?? 
                                $inStockRawProduct->product->retail_price ?? 0;
                    
                    $valueOfInStock += $inStockRawProduct->quantity * $unitPrice;
                    $totalInStockQuantity += $inStockRawProduct->quantity;
                }

                // NEW FIELDS: Additional statistics for frontend
                
                // Count of raw materials specifically (checking both possible values)
                $totalRawMaterialsCount = RawProduct::query()
                    ->whereIn('product_type', ['raw-material', 'raw_material'])
                    ->count();
                
                // Total production quantity from manufacturing
                $totalProductionQuantity = Production::query()->sum('no_of_quantity');
                
                // Total filling quantity from fillings
                $totalFillingQuantity = Filling::query()->sum('filling_quantity');

                return [
                    // Existing fields
                    'totalRawProducts' => $totalRawProducts,
                    'outStockRawProducts' => $outStockRawProducts,
                    'inStockRawProducts' => $inStockRawProductsCount,
                    'valueOfInStock' => $valueOfInStock,
                    'totalInStockQuantity' => $totalInStockQuantity,
                    'finishGoodStockIn' => $finishGoodStockIn,
                    
                    // NEW FIELDS for frontend dashboard
                    'totalRawMaterialsCount' => $totalRawMaterialsCount,
                    'totalProductionQuantity' => $totalProductionQuantity,
                    'totalFillingQuantity' => $totalFillingQuantity,
                ];
            },
            'Inventory statistics retrieved successfully',
            'Failed to get inventory statistics'
        );
    }

    public function getChartValues(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $totalRawProducts = RawProduct::query()->count();
                $outStockRawProducts = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('quantity', '<=', 0)
                    ->count();
                $inStockRawProducts = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('quantity', '>', 0)
                    ->count();

                $goodReceiveNoteItems = GoodReceiveNote::query()
                    ->whereDoesntHave('goodReceiveNoteVendorBill')
                    ->get();

                $itemWithNotVendorBill = [];
                foreach ($goodReceiveNoteItems as $goodReceiveNoteItem) {
                    $itemWithNotVendorBill[] = $goodReceiveNoteItem->rawProducts->id;
                }

                $itemWithNotVendorBill = array_unique($itemWithNotVendorBill);

                return [
                    'totalRawProducts' => $totalRawProducts,
                    'outStockRawProducts' => $outStockRawProducts,
                    'inStockRawProducts' => $inStockRawProducts,
                    'itemWithNotVendorBill' => count($itemWithNotVendorBill)
                ];
            },
            'Inventory chart data retrieved successfully',
            'Failed to get inventory chart data'
        );
    }

    public function getRecentPurchases()
    {
        return $this->doDBTransaction(
            function () {
                $vendorBills = GoodReceiveNoteVendorBill::query()
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get();
                $recentPurchases = [];
                foreach ($vendorBills as $vendorBill) {
                    $goodReceiveNote = $vendorBill->goodReceiveNote;
                    foreach ($goodReceiveNote->rawProducts as $rawProduct) {
                        if (count($recentPurchases) < 5) {
                            $recentPurchases[] = [
                                'id' => $rawProduct->id,
                                'item_code' => $rawProduct->rawProduct->item_code,
                                'item_name' => $rawProduct->rawProduct->title,
                                'quantity' => $rawProduct->received_quantity,
                                'unit' => $rawProduct->rawProduct->unit->name,
                                'valuated_unit_price' => $rawProduct->rawProduct->valuated_unit_price,
                                'purchased_price' => $rawProduct->unit_price,
                                'total_price' => $rawProduct->quantity * $rawProduct->unit_price,
                                'created_at' => $rawProduct->created_at
                            ];
                        }
                    }
                }
                return $recentPurchases;
            },
            'Recent purchases retrieved successfully',
            'Failed to get recent purchases'
        );
    }
}
