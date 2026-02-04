<?php

namespace App\Helpers;

use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionStageConsumption;
use App\Models\Workflow;
use App\Models\WorkflowItemConsumption;
use App\Models\ItemConsumed;
use App\Models\Inventory\RawProduct;
use App\Models\PipelineStage;
use Illuminate\Support\Facades\DB;

/**
 * Helper class for calculating filling costs in production workflow.
 * Provides reusable methods for material cost calculations across production stages.
 */
class FillingCostCalculator
{
    /**
     * Calculate total material cost from previous stages up to a specific stage.
     *
     * @param int $productionId The production ID
     * @param int $upToStageId The stage ID up to which to calculate (inclusive)
     * @return array ['total_kg' => float, 'total_cost' => float, 'breakdown' => array]
     */
    public static function calculateTotalMaterialCost(int $productionId, int $upToStageId): array
    {
        $production = Production::findOrFail($productionId);
        
        // Get all stages up to the specified stage
        $pipeline = $production->pipeline;
        if (!$pipeline) {
            return [
                'total_kg' => 0,
                'total_cost' => 0,
                'breakdown' => [],
                'debug' => ['error' => 'No pipeline found for production']
            ];
        }

        // Get stages in order up to the specified stage
        $targetStage = PipelineStage::findOrFail($upToStageId);
        $allStages = $pipeline->stages()->orderBy('order')->get();
        
        $stagesUpToTarget = $allStages->filter(function ($stage) use ($targetStage) {
            return $stage->order <= $targetStage->order;
        });

        // Debug info
        $debugInfo = [
            'production_id' => $productionId,
            'pipeline_id' => $pipeline->id,
            'target_stage_id' => $upToStageId,
            'target_stage_name' => $targetStage->name,
            'target_stage_order' => $targetStage->order,
            'stages_checked' => $stagesUpToTarget->pluck('name', 'id')->toArray(),
            'workflow_consumptions_found' => 0,
            'item_consumed_found' => 0,
            'stage_consumptions_found' => 0,
        ];

        $totalKg = 0;
        $totalCost = 0;
        $breakdown = [];

        foreach ($stagesUpToTarget as $stage) {
            $stageItems = [];
            
            // ✅ FIX: Use ONLY ItemConsumed table as the authoritative source
            // ItemConsumed is the single source of truth for actual material consumption
            // Using multiple sources (WorkflowItemConsumption, ProductionStageConsumption) causes duplicates
            
            $directConsumptions = ItemConsumed::where('production_id', $productionId)
                ->where('stage_id', $stage->id)
                ->with('material')
                ->get();

            // Track unique materials to avoid duplicates within the same stage
            $processedMaterials = [];

            foreach ($directConsumptions as $consumption) {
                $debugInfo['item_consumed_found']++;
                $material = $consumption->material;
                if (!$material) continue;

                $materialId = $material->id;
                $quantity = (float) $consumption->consumed_quantity;
                
                // Get material price (valuated unit price)
                $pricePerKg = getValuatedUnitPrice($materialId, 'opening_price');
                $cost = $quantity * $pricePerKg;

                // Create a unique key for this material in this stage
                $uniqueKey = $materialId . '_' . ($consumption->is_formula_item ? 'formula' : 'extra');
                
                // Check if we've already processed this exact material entry
                if (!isset($processedMaterials[$uniqueKey])) {
                    $processedMaterials[$uniqueKey] = [
                        'material_id' => $materialId,
                        'material' => $material->title,
                        'item_code' => $material->item_code,
                        'quantity' => 0,
                        'price_per_kg' => round($pricePerKg, 2),
                        'cost' => 0,
                        'is_formula_item' => $consumption->is_formula_item
                    ];
                }
                
                // Accumulate quantities and costs for this material
                $processedMaterials[$uniqueKey]['quantity'] += $quantity;
                $processedMaterials[$uniqueKey]['cost'] += $cost;
                
                $totalKg += $quantity;
                $totalCost += $cost;
            }

            // Convert processed materials to array and round values
            foreach ($processedMaterials as $item) {
                $stageItems[] = [
                    'material_id' => $item['material_id'],
                    'material' => $item['material'],
                    'item_code' => $item['item_code'],
                    'quantity' => round($item['quantity'], 4),
                    'price_per_kg' => $item['price_per_kg'],
                    'cost' => round($item['cost'], 2),
                    'is_formula_item' => $item['is_formula_item']
                ];
            }

            if (!empty($stageItems)) {
                $breakdown[] = [
                    'stage_id' => $stage->id,
                    'stage_name' => $stage->name,
                    'stage_order' => $stage->order,
                    'items' => $stageItems
                ];
            }
        }

        return [
            'total_kg' => round($totalKg, 4),
            'total_cost' => round($totalCost, 2),
            'breakdown' => $breakdown,
            'debug' => $debugInfo
        ];
    }

    /**
     * Calculate the number of items required based on total kg and capacity per item.
     *
     * @param float $totalKg Total kilograms to be packaged
     * @param float $capacityPerItem Capacity per packaging item (in kg)
     * @return int Number of items required (rounded up)
     */
    public static function calculateItemsRequired(float $totalKg, float $capacityPerItem): int
    {
        if ($capacityPerItem <= 0) {
            throw new \InvalidArgumentException('Capacity per item must be greater than zero');
        }

        return (int) ceil($totalKg / $capacityPerItem);
    }

    /**
     * Calculate the cost per item including material and packaging costs.
     *
     * @param float $totalCost Total material cost
     * @param int $itemsRequired Number of items being produced
     * @param float $packagingCharge Cost per packaging item
     * @return float Cost per item
     */
    public static function calculateCostPerItem(float $totalCost, int $itemsRequired, float $packagingCharge): float
    {
        if ($itemsRequired <= 0) {
            throw new \InvalidArgumentException('Items required must be greater than zero');
        }

        $materialCostPerItem = $totalCost / $itemsRequired;
        return $materialCostPerItem + $packagingCharge;
    }

    /**
     * Calculate the total filling cost.
     *
     * @param int $itemsRequired Number of items being produced
     * @param float $costPerItem Cost per item
     * @return float Total filling cost
     */
    public static function calculateTotalFillingCost(int $itemsRequired, float $costPerItem): float
    {
        return $itemsRequired * $costPerItem;
    }

    /**
     * Calculate complete filling cost breakdown (combines all helper methods).
     *
     * @param int $productionId The production ID
     * @param int $upToStageId Stage ID up to which to calculate material costs
     * @param int $packagingItemId ID of the packaging material/raw product
     * @param int $packagingQuantity Quantity of packaging items to use
     * @param float $capacityPerItem Capacity per packaging item (in kg)
     * @param bool $useConsumedQuantity If true, divide by consumed qty; if false, divide by batch size
     * @return array Complete filling cost breakdown
     */
    public static function calculateCompleteFillingCost(
        int $productionId,
        int $upToStageId,
        int $packagingItemId,
        int $packagingQuantity,
        float $capacityPerItem,
        bool $useConsumedQuantity = true
    ): array {
        // Get production details
        $production = Production::findOrFail($productionId);
        
        // Get total material cost from previous stages
        $materialSummary = self::calculateTotalMaterialCost($productionId, $upToStageId);
        
        // Get packaging material details
        $packagingItem = RawProduct::findOrFail($packagingItemId);
        $packagingChargePerItem = getValuatedUnitPrice($packagingItem->id, 'opening_price');

        // Determine division quantity: consumed qty OR batch size
        $divisionQuantity = $useConsumedQuantity 
            ? $materialSummary['total_kg'] 
            : ($production->batch_size ?? $materialSummary['total_kg']);
        
        // Prevent division by zero
        if ($divisionQuantity <= 0) {
            $divisionQuantity = $materialSummary['total_kg'] > 0 ? $materialSummary['total_kg'] : 1;
        }

        // Calculate cost per kg: total_cost / division_quantity
        $costPerKg = $materialSummary['total_cost'] / $divisionQuantity;
        
        // Calculate material cost per item: capacity_per_item * cost_per_kg
        $materialCostPerItem = $capacityPerItem * $costPerKg;
        
        // Calculate total cost per item: material_cost_per_item + packaging_charge
        $totalCostPerItem = $materialCostPerItem + $packagingChargePerItem;
        
        // Calculate total filling cost: total_cost_per_item * packaging_quantity
        $totalFillingCost = $totalCostPerItem * $packagingQuantity;

        return [
            'total_material_kg' => round($materialSummary['total_kg'], 4),
            'total_material_cost' => round($materialSummary['total_cost'], 2),
            'division_quantity' => round($divisionQuantity, 4),
            'use_consumed_quantity' => $useConsumedQuantity,
            'batch_size' => $production->batch_size ?? null,
            'cost_per_kg' => round($costPerKg, 2),
            'packaging_item_id' => $packagingItem->id,
            'packaging_item' => $packagingItem->title,
            'packaging_item_code' => $packagingItem->item_code,
            'capacity_per_item' => round($capacityPerItem, 4),
            'packaging_quantity' => $packagingQuantity,
            'packaging_charge' => round($packagingChargePerItem, 2), // ✅ Frontend compatibility alias
            'packaging_charge_per_item' => round($packagingChargePerItem, 2),
            'items_required' => $packagingQuantity, // ✅ Frontend compatibility alias
            'material_cost_per_item' => round($materialCostPerItem, 2),
            'total_cost_per_item' => round($totalCostPerItem, 2),
            'total_filling_cost' => round($totalFillingCost, 2),
            'material_breakdown' => $materialSummary['breakdown'],
            'debug' => $materialSummary['debug'] ?? null
        ];
    }
}
