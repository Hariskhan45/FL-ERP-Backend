<?php

namespace App\Services;

use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\Production;
use App\Models\Sale\SaleInvoiceItem;
use App\Models\Sale\SaleItemBatchAllocation;
use App\Models\Warehouse\ProductStock;
use App\Models\ItemConsumed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * STEP 13: Formula-Wise Stock Aggregation Service
 * 
 * Aggregates stock quantities across all batches for a formula to show in sales.
 * Provides formula-level stock summary instead of batch-level.
 */
class FinishedGoodsService
{
    /**
     * Get formula stock summary for sales.
     * 
     * Aggregates all available drums across batches for a formula.
     * 
     * @param int $formulaId
     * @return array
     */
    public function getFormulaStockSummary(int $formulaId): array
    {
        $formula = Formulation::with(['category', 'colorCode'])->find($formulaId);

        if (!$formula) {
            return [
                'success' => false,
                'message' => 'Formula not found',
                'formula_id' => $formulaId,
            ];
        }

        // Get all productions for this formula where:
        // - show_in_finished_goods = true
        // - Filling stage is completed (filling_completed_at is set)
        // - Status = completed or partial
        $productions = Production::where('formula_id', $formulaId)
            ->where('show_in_finished_goods', true)
            ->whereNotNull('filling_completed_at')
            ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial'])
            ->orderBy('created_at', 'asc') // FIFO order
            ->get();

        $batchesBreakdown = [];
        $totalDrumsAvailable = 0;
        $capacityPerDrum = 0;
        $capacityUnit = 'kg';
        $drumPrice = 0;

        foreach ($productions as $production) {
            // Get filled drums from filling calculations
            $filledDrums = $this->getFilledDrumsForProduction($production->id);
            
            // Get sold drums from sale allocations
            $soldDrums = $this->getSoldDrumsForProduction($production->id);
            
            // Calculate available
            $availableDrums = max(0, $filledDrums['total_drums'] - $soldDrums);

            if ($availableDrums > 0) {
                // Get capacity info from this batch
                $batchCapacity = $filledDrums['capacity'] ?? 0;
                $batchCapacityUnit = $filledDrums['capacity_unit'] ?? 'kg';
                $batchDrumPrice = $filledDrums['drum_price'] ?? 0;
                
                $batchesBreakdown[] = [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'total_filled' => $filledDrums['total_drums'],
                    'total_sold' => $soldDrums,
                    'drums' => $availableDrums,
                    'capacity_per_drum' => $batchCapacity,
                    'capacity_unit' => $batchCapacityUnit,
                    'drum_price' => $batchDrumPrice,
                    'created_at' => $production->created_at->toISOString(),
                ];

                $totalDrumsAvailable += $availableDrums;

                // Get capacity info from the first batch for summary
                if ($capacityPerDrum == 0 && $batchCapacity > 0) {
                    $capacityPerDrum = $batchCapacity;
                    $capacityUnit = $batchCapacityUnit;
                    $drumPrice = $batchDrumPrice;
                }
            }
        }

        // Also check product_stocks table for finish_goods
        $finishGoodsStock = ProductStock::where('stock_type', 'finish_goods')
            ->whereHas('production', function ($q) use ($formulaId) {
                $q->where('formula_id', $formulaId);
            })
            ->sum('quantity');

        // Build capacity label
        $capacityLabel = $capacityPerDrum > 0 
            ? "{$capacityPerDrum}{$capacityUnit}/drum" 
            : 'N/A';

        Log::info("Formula stock summary calculated", [
            'formula_id' => $formulaId,
            'formula_name' => $formula->formula_name,
            'total_drums_available' => $totalDrumsAvailable,
            'batches_count' => count($batchesBreakdown),
            'finish_goods_stock' => $finishGoodsStock,
        ]);

        return [
            'success' => true,
            'formula_id' => $formulaId,
            'formula_name' => $formula->formula_name,
            'formula_code' => $formula->formula_code,
            'color' => $formula->colorCode?->name ?? null,
            'color_code' => $formula->colorCode?->code ?? null,
            'category' => $formula->category?->name ?? null,
            'capacity_per_drum' => $capacityPerDrum,
            'capacity_unit' => $capacityUnit,
            'capacity_label' => $capacityLabel,
            'total_drums_available' => $totalDrumsAvailable,
            'total_kg_available' => $totalDrumsAvailable * $capacityPerDrum,
            'drum_price' => $drumPrice,
            'total_value' => $totalDrumsAvailable * $drumPrice,
            'batches_breakdown' => $batchesBreakdown, // For internal allocation, not shown to user
            'finish_goods_stock' => $finishGoodsStock,
        ];
    }

    /**
     * Get all formulas with available stock for sales dropdown.
     * 
     * @return array
     */
    public function getAllFormulasWithStock(): array
    {
        // Get all formulas that have productions with finished goods
        $formulaIds = Production::where('show_in_finished_goods', true)
            ->whereNotNull('filling_completed_at')
            ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial'])
            ->pluck('formula_id')
            ->filter()
            ->unique()
            ->toArray();

        $results = [];

        foreach ($formulaIds as $formulaId) {
            $summary = $this->getFormulaStockSummary($formulaId);
            
            if ($summary['success'] && $summary['total_drums_available'] > 0) {
                $results[] = [
                    'formula_id' => $summary['formula_id'],
                    'formula_name' => $summary['formula_name'],
                    'formula_code' => $summary['formula_code'],
                    'color' => $summary['color'],
                    'color_code' => $summary['color_code'],
                    'category' => $summary['category'],
                    'capacity' => $summary['capacity_label'],
                    'capacity_per_drum' => $summary['capacity_per_drum'],
                    'capacity_unit' => $summary['capacity_unit'],
                    'total_drums' => $summary['total_drums_available'], // For frontend dropdown
                    'available_quantity' => $summary['total_drums_available'],
                    'total_kg' => $summary['total_kg_available'],
                    'unit' => 'drum',
                    'drum_price' => $summary['drum_price'],
                    'total_value' => $summary['total_value'],
                    'batches_breakdown' => $summary['batches_breakdown'], // For multi-batch allocation
                ];
            }
        }

        // Return just the array - doDBTransaction will wrap it
        return $results;
    }

    /**
     * Get filled drums for a production.
     * 
     * @param int $productionId
     * @return array
     */
    protected function getFilledDrumsForProduction(int $productionId): array
    {
        $totalDrums = 0;
        $capacity = 0;
        $capacityUnit = 'kg';
        $drumPrice = 0;
        $totalFilledKg = 0;

        // Get filling materials from ItemConsumed (same approach as InventoryReportController)
        $fillingItems = ItemConsumed::where('production_id', $productionId)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->with('material')
            ->get();

        Log::info("getFilledDrumsForProduction - ItemConsumed query", [
            'production_id' => $productionId,
            'filling_items_count' => $fillingItems->count(),
            'filling_items' => $fillingItems->map(function($item) {
                return [
                    'id' => $item->id,
                    'material_id' => $item->material_id,
                    'consumed_quantity' => $item->consumed_quantity,
                    'unit' => $item->unit,
                    'notes' => $item->notes,
                    'stage_id' => $item->stage_id,
                ];
            })->toArray()
        ]);

        foreach ($fillingItems as $item) {
            // Parse notes to get drum info: "Packing: 10 kg × 5 DRUM"
            $notes = $item->notes ?? '';
            $kgPerDrum = $this->extractKgPerDrumFromNotes($notes);
            $numDrums = $this->extractNumDrumsFromNotes($notes);
            
            Log::info("getFilledDrumsForProduction - Parsing item", [
                'production_id' => $productionId,
                'item_id' => $item->id,
                'notes' => $notes,
                'extracted_kg_per_drum' => $kgPerDrum,
                'extracted_num_drums' => $numDrums,
                'consumed_quantity' => $item->consumed_quantity,
            ]);
            
            if ($numDrums > 0) {
                $totalDrums += $numDrums;
                $totalFilledKg += ($numDrums * $kgPerDrum);
            }
            
            // Get capacity from the first valid entry
            if ($capacity == 0 && $kgPerDrum > 0) {
                $capacity = $kgPerDrum;
                // ✅ FIX: Get retail_price from FillingCalculation instead of valuation price
                $fillingCalc = FillingCalculation::where('production_id', $productionId)
                    ->where('raw_product_id', $item->material_id)
                    ->where('capacity', $kgPerDrum)
                    ->orderBy('created_at', 'desc')
                    ->first();

                if ($fillingCalc && $fillingCalc->retail_price > 0) {
                    $drumPrice = $fillingCalc->retail_price;
                } else {
                    // Fallback to valuation if retail_price not set
                    if ($item->material) {
                        $drumPrice = getValuatedUnitPrice($item->material->id, 'opening_price') ?? 0;
                    }
                }
            }
        }

        // Fallback: Check filling calculations if no ItemConsumed data
        if ($totalDrums == 0) {
            $fillingCalcs = FillingCalculation::where('production_id', $productionId)->get();
            
            Log::info("getFilledDrumsForProduction - Fallback to FillingCalculation", [
                'production_id' => $productionId,
                'filling_calcs_count' => $fillingCalcs->count(),
            ]);
            
            foreach ($fillingCalcs as $calc) {
                $totalDrums += $calc->required_quantity ?? 0;
                if ($capacity == 0 && $calc->capacity > 0) {
                    $capacity = $calc->capacity;
                    // ✅ FIX: Use retail_price from FillingCalculation instead of unit_price
                    $drumPrice = $calc->retail_price ?? $calc->unit_price ?? 0;
                }
            }
        }

        // Fallback: Check product_stocks for finish_goods
        // IMPORTANT: This is in KG, not drums! Only use if we have capacity to convert
        if ($totalDrums == 0) {
            $stockQuantityKg = ProductStock::where('production_id', $productionId)
                ->where('stock_type', 'finish_goods')
                ->sum('quantity');
            
            Log::info("getFilledDrumsForProduction - Fallback to ProductStock", [
                'production_id' => $productionId,
                'stock_quantity_kg' => $stockQuantityKg,
                'capacity' => $capacity,
            ]);
            
            // If we have capacity info, convert kg to drums
            // Otherwise, DO NOT use this as drum count (it's kg, not drums!)
            if ($capacity > 0 && $stockQuantityKg > 0) {
                $totalDrums = floor($stockQuantityKg / $capacity);
                $totalFilledKg = $stockQuantityKg;
                
                Log::info("getFilledDrumsForProduction - Converted kg to drums", [
                    'production_id' => $productionId,
                    'stock_quantity_kg' => $stockQuantityKg,
                    'capacity_per_drum' => $capacity,
                    'calculated_drums' => $totalDrums,
                ]);
            }
            // If no capacity info, we cannot determine drum count from kg
            // Leave totalDrums as 0 - this production doesn't have proper filling data
        }

        Log::info("getFilledDrumsForProduction - Final result", [
            'production_id' => $productionId,
            'total_drums' => $totalDrums,
            'total_filled_kg' => $totalFilledKg,
            'capacity' => $capacity,
            'drum_price' => $drumPrice,
        ]);

        return [
            'total_drums' => $totalDrums,
            'capacity' => $capacity,
            'capacity_unit' => $capacityUnit,
            'drum_price' => $drumPrice,
        ];
    }

    /**
     * Extract kg per drum from notes field
     * Example: "Packing: 3 kg × 1 DRUM" -> 3
     */
    protected function extractKgPerDrumFromNotes($notes)
    {
        if (empty($notes)) {
            return 0;
        }
        
        // Pattern: "Packing: X kg × Y DRUM"
        if (preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg/i', $notes, $matches)) {
            return (float) $matches[1];
        }
        
        return 0;
    }
    
    /**
     * Extract number of drums from notes field
     * Example: "Packing: 3 kg × 1 DRUM" -> 1
     */
    protected function extractNumDrumsFromNotes($notes)
    {
        if (empty($notes)) {
            return 0;
        }
        
        // Pattern: "Packing: X kg × Y DRUM" (supports ×, x, or * as multiplication symbol)
        if (preg_match('/[×x\*]\s*(\d+)\s*DRUM/i', $notes, $matches)) {
            return (int) $matches[1];
        }
        
        return 0;
    }

    /**
     * Get sold drums for a production.
     * 
     * @param int $productionId
     * @return int
     */
    protected function getSoldDrumsForProduction(int $productionId): int
    {
        // Check sale_item_batch_allocations table
        $allocatedQuantity = SaleItemBatchAllocation::where('production_id', $productionId)
            ->sum('allocated_quantity');

        // Also check sale_invoice_items that reference this production directly
        $directSales = SaleInvoiceItem::where('production_id', $productionId)
            ->sum('quantity');

        // Also check delivery_note_items
        $deliveredQuantity = DB::table('delivery_note_items')
            ->where('production_id', $productionId)
            ->sum('quantity');

        return max($allocatedQuantity, $directSales, $deliveredQuantity);
    }

    /**
     * Check if formula has sufficient stock for requested quantity.
     * 
     * @param int $formulaId
     * @param int $quantityRequested
     * @return array
     */
    public function checkStockAvailability(int $formulaId, int $quantityRequested): array
    {
        $summary = $this->getFormulaStockSummary($formulaId);

        if (!$summary['success']) {
            return [
                'available' => false,
                'message' => $summary['message'],
            ];
        }

        $available = $summary['total_drums_available'] >= $quantityRequested;

        return [
            'available' => $available,
            'formula_id' => $formulaId,
            'formula_name' => $summary['formula_name'],
            'requested_quantity' => $quantityRequested,
            'available_quantity' => $summary['total_drums_available'],
            'shortage' => $available ? 0 : ($quantityRequested - $summary['total_drums_available']),
            'message' => $available 
                ? 'Sufficient stock available' 
                : "Insufficient stock. Only {$summary['total_drums_available']} drums available, but {$quantityRequested} requested.",
        ];
    }
}
