<?php

namespace App\Services;

use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionReserve;
use App\Models\Manufacturing\ProductionStageConsumption;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Inventory\RawProduct;
use App\Models\Warehouse\ProductStock;
use Illuminate\Support\Facades\Log;

/**
 * STEP 29 & 30: Filling Cost Service
 * 
 * Purpose: Calculate drum filling costs properly including:
 * - Formula cost per kg
 * - Drum material cost
 * - Handle over-used materials
 */
class FillingCostService
{
    /**
     * STEP 29: Calculate Drum Cost
     * 
     * Calculate unit price for filled drums: formula cost + drum cost
     *
     * @param int $productionId
     * @param int $drumMaterialId
     * @param int $drumsFilled
     * @param float|null $capacityPerDrum
     * @return array
     */
    public function calculateDrumCost(
        int $productionId,
        int $drumMaterialId,
        int $drumsFilled,
        ?float $capacityPerDrum = null
    ): array {
        $production = Production::with([
            'reserves.rawProduct',
            'stageConsumptions.rawProduct',
            'productionItems.rawProduct'
        ])->find($productionId);

        if (!$production) {
            return [
                'success' => false,
                'message' => 'Production not found',
                'data' => null
            ];
        }

        // Get drum material
        $drumMaterial = RawProduct::find($drumMaterialId);
        if (!$drumMaterial) {
            return [
                'success' => false,
                'message' => 'Drum material not found',
                'data' => null
            ];
        }

        // Step 29.1: Get Formula Cost
        $formulaCostData = $this->calculateFormulaCost($production);
        
        // Step 29.2: Get Drum Cost
        $drumCostData = $this->getDrumCost($drumMaterial);
        
        // Get capacity per drum from material or parameter
        $capacity = $capacityPerDrum ?? $drumMaterial->capacity_value ?? 10;
        
        // Step 29.3: Calculate Unit Drum Cost
        $formulaCostPerDrum = $formulaCostData['cost_per_kg'] * $capacity;
        $drumPrice = $drumCostData['unit_price'];
        $unitDrumCost = $formulaCostPerDrum + $drumPrice;
        
        // Step 29.4: Calculate Total
        $totalCost = $unitDrumCost * $drumsFilled;

        return [
            'success' => true,
            'message' => 'Drum cost calculated successfully',
            'data' => [
                // Formula cost breakdown
                'batch_size' => $formulaCostData['batch_size'],
                'adjusted_batch_size' => $formulaCostData['adjusted_batch_size'],
                'total_material_cost' => round($formulaCostData['total_material_cost'], 2),
                'formula_cost_per_kg' => round($formulaCostData['cost_per_kg'], 4),
                
                // Drum details
                'capacity_per_drum' => $capacity,
                'formula_cost_per_drum' => round($formulaCostPerDrum, 2),
                'drum_material_id' => $drumMaterialId,
                'drum_material_name' => $drumMaterial->title,
                'drum_price' => round($drumPrice, 2),
                
                // Final calculations
                'unit_drum_cost' => round($unitDrumCost, 2),
                'drums_filled' => $drumsFilled,
                'total_cost' => round($totalCost, 2),
                
                // Over-usage info (from Step 30)
                'material_used_kg' => $formulaCostData['material_used_kg'],
                'is_over_used' => $formulaCostData['is_over_used'],
                'over_used_kg' => $formulaCostData['over_used_kg'],
                'over_used_cost' => round($formulaCostData['over_used_cost'], 2),
                'actual_cost_per_kg' => round($formulaCostData['actual_cost_per_kg'], 4),
            ]
        ];
    }

    /**
     * STEP 29.1: Calculate Formula Cost
     * 
     * Get production batch size and calculate total material cost
     *
     * @param Production $production
     * @return array
     */
    protected function calculateFormulaCost(Production $production): array
    {
        // Get batch sizes
        $batchSize = (float) ($production->batch_size ?? $production->no_of_quantity ?? 0);
        $adjustedBatchSize = (float) ($production->adjusted_batch_size ?? $production->calculateAdjustedBatchSize());
        
        // Calculate total material cost from reserves
        $reserveCost = $this->calculateReserveCost($production);
        
        // Calculate additional materials cost from stage consumptions
        $additionalCost = $this->calculateAdditionalMaterialsCost($production);
        
        // Total planned cost
        $totalMaterialCost = $reserveCost['total_cost'] + $additionalCost['total_cost'];
        
        // Material actually used (from reserves + additional)
        $materialUsedKg = $reserveCost['total_quantity'] + $additionalCost['total_quantity'];
        
        // STEP 30: Handle Over-Used Materials
        $overUsageData = $this->calculateOverUsage(
            $adjustedBatchSize,
            $materialUsedKg,
            $totalMaterialCost,
            $reserveCost['avg_unit_price']
        );
        
        // Use actual cost per kg if over-used
        $costPerKg = $overUsageData['is_over_used'] 
            ? $overUsageData['actual_cost_per_kg']
            : ($adjustedBatchSize > 0 ? $totalMaterialCost / $adjustedBatchSize : 0);

        return [
            'batch_size' => $batchSize,
            'adjusted_batch_size' => $adjustedBatchSize,
            'reserve_cost' => $reserveCost['total_cost'],
            'additional_cost' => $additionalCost['total_cost'],
            'total_material_cost' => $overUsageData['total_actual_cost'],
            'cost_per_kg' => $costPerKg,
            'material_used_kg' => $materialUsedKg,
            'is_over_used' => $overUsageData['is_over_used'],
            'over_used_kg' => $overUsageData['over_used_kg'],
            'over_used_cost' => $overUsageData['over_used_cost'],
            'actual_cost_per_kg' => $overUsageData['actual_cost_per_kg'],
        ];
    }

    /**
     * Calculate cost from production reserves
     *
     * @param Production $production
     * @return array
     */
    protected function calculateReserveCost(Production $production): array
    {
        $totalCost = 0;
        $totalQuantity = 0;
        $totalUnitPrice = 0;
        $itemCount = 0;

        // Get reserves for this production
        $reserves = ProductionReserve::where('production_id', $production->id)
            ->with('rawProduct')
            ->get();

        foreach ($reserves as $reserve) {
            // Get consumed quantity (or reserved if not consumed yet)
            $quantity = $reserve->consumed_quantity > 0 
                ? $reserve->consumed_quantity 
                : $reserve->reserved_quantity;
            
            // Get unit price using valuation method
            $unitPrice = $this->getMaterialUnitPrice($reserve->raw_product_id);
            
            $totalCost += $quantity * $unitPrice;
            $totalQuantity += $quantity;
            $totalUnitPrice += $unitPrice;
            $itemCount++;
        }

        return [
            'total_cost' => $totalCost,
            'total_quantity' => $totalQuantity,
            'avg_unit_price' => $itemCount > 0 ? $totalUnitPrice / $itemCount : 0,
            'item_count' => $itemCount,
        ];
    }

    /**
     * Calculate cost from additional materials (stage consumptions)
     *
     * @param Production $production
     * @return array
     */
    protected function calculateAdditionalMaterialsCost(Production $production): array
    {
        $totalCost = 0;
        $totalQuantity = 0;

        // Get stage consumptions (additional materials added during production)
        $consumptions = ProductionStageConsumption::where('production_id', $production->id)
            ->with('rawProduct')
            ->get();

        foreach ($consumptions as $consumption) {
            $quantity = $consumption->consumed_quantity ?? 0;
            $unitPrice = $this->getMaterialUnitPrice($consumption->raw_product_id);
            
            $totalCost += $quantity * $unitPrice;
            $totalQuantity += $quantity;
        }

        return [
            'total_cost' => $totalCost,
            'total_quantity' => $totalQuantity,
        ];
    }

    /**
     * STEP 30: Handle Over-Used Materials
     * 
     * Calculate separate costs when materials used exceed batch size
     *
     * @param float $batchSize
     * @param float $materialUsedKg
     * @param float $plannedCost
     * @param float $avgUnitPrice
     * @return array
     */
    protected function calculateOverUsage(
        float $batchSize,
        float $materialUsedKg,
        float $plannedCost,
        float $avgUnitPrice
    ): array {
        // Step 30.1: Detect Over-Usage
        $isOverUsed = $materialUsedKg > $batchSize;
        $overUsedKg = $isOverUsed ? $materialUsedKg - $batchSize : 0;
        
        // Step 30.2: Calculate Separate Costs
        $overUsedCost = 0;
        $totalActualCost = $plannedCost;
        
        if ($isOverUsed && $avgUnitPrice > 0) {
            // Over-used cost = over_used_kg × material_unit_price
            $overUsedCost = $overUsedKg * $avgUnitPrice;
            
            // Total actual cost = batch cost + over-used cost
            $totalActualCost = $plannedCost + $overUsedCost;
        }
        
        // Step 30.3: Adjust Cost Per Kg
        $actualCostPerKg = $materialUsedKg > 0 
            ? $totalActualCost / $materialUsedKg 
            : 0;

        return [
            'is_over_used' => $isOverUsed,
            'over_used_kg' => round($overUsedKg, 3),
            'over_used_cost' => $overUsedCost,
            'total_actual_cost' => $totalActualCost,
            'actual_cost_per_kg' => $actualCostPerKg,
        ];
    }

    /**
     * STEP 29.2: Get Drum Cost
     *
     * @param RawProduct $drumMaterial
     * @return array
     */
    protected function getDrumCost(RawProduct $drumMaterial): array
    {
        $unitPrice = $this->getMaterialUnitPrice($drumMaterial->id);
        
        return [
            'material_id' => $drumMaterial->id,
            'material_name' => $drumMaterial->title,
            'unit_price' => $unitPrice,
            'capacity_value' => $drumMaterial->capacity_value ?? 0,
            'capacity_unit' => $drumMaterial->capacity_unit ?? 'kg',
        ];
    }

    /**
     * Get material unit price using valuation method
     *
     * @param int $rawProductId
     * @return float
     */
    protected function getMaterialUnitPrice(int $rawProductId): float
    {
        // Use the global helper function if available
        if (function_exists('getValuatedUnitPrice')) {
            return (float) (getValuatedUnitPrice($rawProductId, 'opening_price') ?? 0);
        }

        // Fallback: Get from raw product
        $rawProduct = RawProduct::find($rawProductId);
        if ($rawProduct) {
            return (float) ($rawProduct->opening_stock_unit_balance ?? 0);
        }

        return 0;
    }

    /**
     * Calculate and store drum cost for a filling record
     *
     * @param Filling $filling
     * @param int $productionId
     * @return array
     */
    public function calculateAndStoreFillingCost(Filling $filling, int $productionId): array
    {
        $results = [];

        // Get filling calculations (drums filled)
        $fillingCalculations = FillingCalculation::where('filling_id', $filling->id)
            ->where('production_id', $productionId)
            ->get();

        foreach ($fillingCalculations as $calculation) {
            $drumMaterialId = $calculation->raw_product_id;
            $drumsFilled = $calculation->quantity ?? 0;
            $capacityPerDrum = $calculation->capacity ?? null;

            if ($drumsFilled > 0) {
                $costResult = $this->calculateDrumCost(
                    $productionId,
                    $drumMaterialId,
                    $drumsFilled,
                    $capacityPerDrum
                );

                if ($costResult['success']) {
                    // Update the filling calculation with cost data
                    $calculation->update([
                        'unit_cost' => $costResult['data']['unit_drum_cost'],
                        'total_cost' => $costResult['data']['total_cost'],
                        'formula_cost_per_kg' => $costResult['data']['formula_cost_per_kg'],
                        'drum_price' => $costResult['data']['drum_price'],
                    ]);

                    $results[] = [
                        'calculation_id' => $calculation->id,
                        'drum_material' => $costResult['data']['drum_material_name'],
                        'drums_filled' => $drumsFilled,
                        'unit_cost' => $costResult['data']['unit_drum_cost'],
                        'total_cost' => $costResult['data']['total_cost'],
                    ];
                }
            }
        }

        return [
            'success' => true,
            'message' => 'Filling costs calculated and stored',
            'data' => $results,
        ];
    }

    /**
     * Get cost summary for a production batch
     *
     * @param int $productionId
     * @return array
     */
    public function getProductionCostSummary(int $productionId): array
    {
        $production = Production::with([
            'reserves.rawProduct',
            'stageConsumptions.rawProduct',
            'productionFillings.filling.fillingCalculations'
        ])->find($productionId);

        if (!$production) {
            return [
                'success' => false,
                'message' => 'Production not found',
                'data' => null
            ];
        }

        $formulaCostData = $this->calculateFormulaCost($production);

        // Get filling costs
        $fillingCosts = [];
        $totalFillingCost = 0;

        foreach ($production->productionFillings as $productionFilling) {
            $filling = $productionFilling->filling;
            if ($filling) {
                foreach ($filling->fillingCalculations as $calc) {
                    if ($calc->production_id == $productionId) {
                        $cost = $calc->total_cost ?? 0;
                        $totalFillingCost += $cost;
                        $fillingCosts[] = [
                            'filling_id' => $filling->id,
                            'material' => $calc->product->title ?? 'Unknown',
                            'quantity' => $calc->quantity,
                            'unit_cost' => $calc->unit_cost ?? 0,
                            'total_cost' => $cost,
                        ];
                    }
                }
            }
        }

        return [
            'success' => true,
            'message' => 'Production cost summary retrieved',
            'data' => [
                'production_id' => $productionId,
                'batch_number' => $production->batch_number ?? null,
                'batch_size' => $formulaCostData['batch_size'],
                'adjusted_batch_size' => $formulaCostData['adjusted_batch_size'],
                'material_used_kg' => $formulaCostData['material_used_kg'],
                'is_over_used' => $formulaCostData['is_over_used'],
                'over_used_kg' => $formulaCostData['over_used_kg'],
                'formula_cost' => [
                    'reserve_cost' => round($formulaCostData['reserve_cost'], 2),
                    'additional_cost' => round($formulaCostData['additional_cost'], 2),
                    'over_used_cost' => round($formulaCostData['over_used_cost'], 2),
                    'total_cost' => round($formulaCostData['total_material_cost'], 2),
                    'cost_per_kg' => round($formulaCostData['cost_per_kg'], 4),
                ],
                'filling_costs' => $fillingCosts,
                'total_filling_cost' => round($totalFillingCost, 2),
                'grand_total_cost' => round($formulaCostData['total_material_cost'] + $totalFillingCost, 2),
            ]
        ];
    }
}
