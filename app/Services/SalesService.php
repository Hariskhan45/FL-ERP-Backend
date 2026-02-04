<?php

namespace App\Services;

use App\Models\Manufacturing\Production;
use App\Models\Sale\SaleInvoiceItem;
use App\Models\Sale\SaleItemBatchAllocation;
use App\Models\Warehouse\ProductStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * STEP 15: Batch Allocation Logic for Sales
 * 
 * When user sells X drums of a formula, automatically allocate from batches using FIFO.
 * This is called internally when sale is created, not exposed to frontend.
 */
class SalesService
{
    protected FinishedGoodsService $finishedGoodsService;

    public function __construct(FinishedGoodsService $finishedGoodsService)
    {
        $this->finishedGoodsService = $finishedGoodsService;
    }

    /**
     * Allocate batches for a sale using FIFO.
     * 
     * @param int $formulaId
     * @param int $quantityRequested Number of drums
     * @param int|null $saleInvoiceItemId Optional - if provided, creates allocation records
     * @return array
     */
    public function allocateBatchesForSale(int $formulaId, int $quantityRequested, ?int $saleInvoiceItemId = null): array
    {
        Log::info("Starting batch allocation for sale", [
            'formula_id' => $formulaId,
            'quantity_requested' => $quantityRequested,
            'sale_invoice_item_id' => $saleInvoiceItemId,
        ]);

        // Step 15.1: Get Available Batches
        $availableBatches = $this->getAvailableBatches($formulaId);

        if (empty($availableBatches)) {
            return [
                'success' => false,
                'allocated' => false,
                'message' => 'No available stock for this formula',
                'allocations' => [],
                'total_allocated' => 0,
                'total_cost' => 0,
            ];
        }

        // Step 15.2: Allocate Quantity using FIFO
        $allocations = [];
        $remainingNeeded = $quantityRequested;
        $totalCost = 0;
        $allocationOrder = 1;

        foreach ($availableBatches as $batch) {
            if ($remainingNeeded <= 0) {
                break;
            }

            $availableInBatch = $batch['available_quantity'];
            $allocateFromBatch = min($availableInBatch, $remainingNeeded);

            if ($allocateFromBatch > 0) {
                $batchCost = $allocateFromBatch * ($batch['unit_cost'] ?? 0);
                
                $allocations[] = [
                    'production_id' => $batch['production_id'],
                    'batch_number' => $batch['batch_number'],
                    'quantity' => $allocateFromBatch,
                    'unit_cost' => $batch['unit_cost'] ?? 0,
                    'total_cost' => $batchCost,
                    'allocation_order' => $allocationOrder,
                ];

                $totalCost += $batchCost;
                $remainingNeeded -= $allocateFromBatch;
                $allocationOrder++;

                Log::info("Allocated from batch", [
                    'production_id' => $batch['production_id'],
                    'batch_number' => $batch['batch_number'],
                    'allocated_quantity' => $allocateFromBatch,
                    'remaining_needed' => $remainingNeeded,
                ]);
            }
        }

        // Check if we could allocate everything
        if ($remainingNeeded > 0) {
            $totalAllocated = $quantityRequested - $remainingNeeded;
            return [
                'success' => false,
                'allocated' => false,
                'message' => "Insufficient stock. Only {$totalAllocated} drums available, but {$quantityRequested} requested.",
                'allocations' => $allocations,
                'total_allocated' => $totalAllocated,
                'total_cost' => $totalCost,
                'shortage' => $remainingNeeded,
            ];
        }

        // Step 15.3: Create Allocation Records (if sale_invoice_item_id provided)
        if ($saleInvoiceItemId) {
            $this->createAllocationRecords($saleInvoiceItemId, $allocations);
        }

        Log::info("Batch allocation completed successfully", [
            'formula_id' => $formulaId,
            'total_allocated' => $quantityRequested,
            'total_cost' => $totalCost,
            'batches_used' => count($allocations),
        ]);

        return [
            'success' => true,
            'allocated' => true,
            'message' => 'Stock allocated successfully',
            'allocations' => $allocations,
            'total_allocated' => $quantityRequested,
            'total_cost' => $totalCost,
        ];
    }

    /**
     * Get available batches for a formula, ordered by FIFO.
     * 
     * @param int $formulaId
     * @return array
     */
    protected function getAvailableBatches(int $formulaId): array
    {
        // Get productions for formula where:
        // - show_in_finished_goods = true
        // - Has available stock (not fully sold)
        // - Order by created_at ASC (FIFO)
        $productions = Production::where('formula_id', $formulaId)
            ->where('show_in_finished_goods', true)
            ->whereNotNull('filling_completed_at')
            ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial'])
            ->orderBy('created_at', 'asc') // FIFO
            ->get();

        $batches = [];

        foreach ($productions as $production) {
            // Get total filled quantity
            $filledQuantity = $this->getFilledQuantity($production->id);
            
            // Get already allocated/sold quantity
            $allocatedQuantity = $this->getAllocatedQuantity($production->id);
            
            // Calculate available
            $availableQuantity = max(0, $filledQuantity - $allocatedQuantity);

            if ($availableQuantity > 0) {
                // Get unit cost from production
                $unitCost = $this->getUnitCost($production);

                $batches[] = [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'total_filled' => $filledQuantity,
                    'total_allocated' => $allocatedQuantity,
                    'available_quantity' => $availableQuantity,
                    'unit_cost' => $unitCost,
                    'created_at' => $production->created_at->toISOString(),
                ];
            }
        }

        return $batches;
    }

    /**
     * Get filled quantity for a production.
     * 
     * @param int $productionId
     * @return float
     */
    protected function getFilledQuantity(int $productionId): float
    {
        // Check product_stocks for finish_goods
        $stockQuantity = ProductStock::where('production_id', $productionId)
            ->where('stock_type', 'finish_goods')
            ->sum('quantity');

        // Also check filling_calculations
        $fillingQuantity = DB::table('filling_calculations')
            ->where('production_id', $productionId)
            ->sum('required_quantity');

        return max($stockQuantity, $fillingQuantity);
    }

    /**
     * Get already allocated quantity for a production.
     * 
     * @param int $productionId
     * @return float
     */
    protected function getAllocatedQuantity(int $productionId): float
    {
        // Check sale_item_batch_allocations
        $allocatedFromTable = SaleItemBatchAllocation::where('production_id', $productionId)
            ->sum('allocated_quantity');

        // Also check direct sales from sale_invoice_items
        $directSales = SaleInvoiceItem::where('production_id', $productionId)
            ->sum('quantity');

        // Check delivery_note_items
        $delivered = DB::table('delivery_note_items')
            ->where('production_id', $productionId)
            ->sum('quantity');

        return max($allocatedFromTable, $directSales, $delivered);
    }

    /**
     * Get unit cost for a production.
     * 
     * @param Production $production
     * @return float
     */
    protected function getUnitCost(Production $production): float
    {
        // Try to get from filling calculations
        $fillingCost = DB::table('filling_calculations')
            ->where('production_id', $production->id)
            ->avg('unit_price');

        if ($fillingCost > 0) {
            return (float) $fillingCost;
        }

        // Fallback: calculate from production cost
        // This would need to be implemented based on your cost calculation logic
        return 0;
    }

    /**
     * Create allocation records in the database.
     * 
     * @param int $saleInvoiceItemId
     * @param array $allocations
     * @return void
     */
    protected function createAllocationRecords(int $saleInvoiceItemId, array $allocations): void
    {
        foreach ($allocations as $allocation) {
            SaleItemBatchAllocation::create([
                'sale_invoice_item_id' => $saleInvoiceItemId,
                'production_id' => $allocation['production_id'],
                'batch_number' => $allocation['batch_number'],
                'allocated_quantity' => $allocation['quantity'],
                'unit_cost' => $allocation['unit_cost'],
                'total_cost' => $allocation['total_cost'],
                'allocation_order' => $allocation['allocation_order'],
            ]);

            Log::info("Created batch allocation record", [
                'sale_invoice_item_id' => $saleInvoiceItemId,
                'production_id' => $allocation['production_id'],
                'allocated_quantity' => $allocation['quantity'],
            ]);
        }
    }

    /**
     * Update stock after sale allocation.
     * 
     * @param array $allocations
     * @return void
     */
    public function updateStockAfterSale(array $allocations): void
    {
        foreach ($allocations as $allocation) {
            // Update product_stocks
            $stock = ProductStock::where('production_id', $allocation['production_id'])
                ->where('stock_type', 'finish_goods')
                ->first();

            if ($stock) {
                $newQuantity = max(0, $stock->quantity - $allocation['quantity']);
                $stock->update([
                    'quantity' => $newQuantity,
                    'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                ]);

                Log::info("Updated stock after sale", [
                    'production_id' => $allocation['production_id'],
                    'old_quantity' => $stock->quantity,
                    'sold_quantity' => $allocation['quantity'],
                    'new_quantity' => $newQuantity,
                ]);
            }
        }
    }

    /**
     * Reverse allocation (for cancelled sales).
     * 
     * @param int $saleInvoiceItemId
     * @return void
     */
    public function reverseAllocation(int $saleInvoiceItemId): void
    {
        $allocations = SaleItemBatchAllocation::where('sale_invoice_item_id', $saleInvoiceItemId)->get();

        foreach ($allocations as $allocation) {
            // Restore stock
            $stock = ProductStock::where('production_id', $allocation->production_id)
                ->where('stock_type', 'finish_goods')
                ->first();

            if ($stock) {
                $stock->increment('quantity', $allocation->allocated_quantity);
                $stock->update(['stock_status' => 'in_stock']);
            }

            // Delete allocation record
            $allocation->delete();

            Log::info("Reversed batch allocation", [
                'sale_invoice_item_id' => $saleInvoiceItemId,
                'production_id' => $allocation->production_id,
                'restored_quantity' => $allocation->allocated_quantity,
            ]);
        }
    }
}
