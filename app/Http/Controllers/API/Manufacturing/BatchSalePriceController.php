<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\Controller;
use App\Models\BatchSalePrice;
use App\Models\Manufacturing\Production;
use App\Models\ItemConsumed;
use App\Traits\ResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class BatchSalePriceController extends Controller
{
    use ResponseTrait;

    /**
     * Get sale prices for a production batch.
     * Also creates initial records if they don't exist.
     */
    public function getForProduction($productionId)
    {
        try {
            $production = Production::with(['formulation'])->findOrFail($productionId);
            
            // Check if production has completed filling stage
            if (!$production->filling_completed_at) {
                return $this->sendError('Production has not completed filling stage yet.', [], 400);
            }

            // Get filling items from ItemConsumed
            $fillingItems = ItemConsumed::where('production_id', $productionId)
                ->whereHas('stage', function($q) {
                    $q->where('is_filling_stage', true);
                })
                ->with(['material'])
                ->get();

            if ($fillingItems->isEmpty()) {
                return $this->sendError('No filling items found for this production.', [], 404);
            }

            $salePrices = [];

            foreach ($fillingItems as $item) {
                // Parse notes to get capacity
                $notes = $item->notes ?? '';
                $capacity = $this->extractCapacityFromNotes($notes);
                $numUnits = $this->extractNumUnitsFromNotes($notes);

                if ($numUnits <= 0) continue;

                // Calculate cost per unit
                $costPerUnit = $this->calculateCostPerUnit($production, $item, $capacity, $numUnits);

                // Find or create sale price record
                $salePrice = BatchSalePrice::firstOrCreate(
                    [
                        'production_id' => $productionId,
                        'raw_product_id' => $item->material_id,
                        'capacity' => $capacity,
                    ],
                    [
                        'company_id' => auth()->user()->company_id,
                        'branch_id' => auth()->user()->branch_id,
                        'batch_number' => $production->batch_number,
                        'cost_per_unit' => $costPerUnit,
                        'sale_price' => 0,
                        'is_price_set' => false,
                        'created_by' => auth()->id(),
                    ]
                );

                // Update cost if it changed
                if ($salePrice->cost_per_unit != $costPerUnit) {
                    $salePrice->update(['cost_per_unit' => $costPerUnit]);
                }

                $salePrices[] = [
                    'id' => $salePrice->id,
                    'production_id' => $productionId,
                    'batch_number' => $production->batch_number,
                    'raw_product_id' => $item->material_id,
                    'material_name' => $item->material->title ?? 'Unknown',
                    'material_code' => $item->material->item_code ?? '',
                    'capacity' => $capacity,
                    'num_units' => $numUnits,
                    'cost_per_unit' => round((float)$costPerUnit, 2),
                    'sale_price' => round((float)$salePrice->sale_price, 2),
                    'is_price_set' => $salePrice->is_price_set,
                ];
            }

            return $this->sendResponse([
                'production_id' => $productionId,
                'batch_number' => $production->batch_number,
                'formula_name' => $production->formulation->formula_name ?? 'Unknown',
                'items' => $salePrices,
                'all_prices_set' => collect($salePrices)->every(fn($item) => $item['is_price_set']),
            ], 'Sale prices retrieved successfully.');

        } catch (\Exception $e) {
            Log::error('Error getting sale prices for production', [
                'production_id' => $productionId,
                'error' => $e->getMessage()
            ]);
            return $this->sendError('Failed to get sale prices: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Update sale prices for a production batch.
     */
    public function update(Request $request, $productionId)
    {
        try {
            $validated = $request->validate([
                'prices' => 'required|array',
                'prices.*.raw_product_id' => 'required|integer',
                'prices.*.capacity' => 'required|numeric',
                'prices.*.sale_price' => 'required|numeric|min:0',
            ]);

            $production = Production::findOrFail($productionId);

            DB::beginTransaction();

            foreach ($validated['prices'] as $priceData) {
                BatchSalePrice::updateOrCreate(
                    [
                        'production_id' => $productionId,
                        'raw_product_id' => $priceData['raw_product_id'],
                        'capacity' => $priceData['capacity'],
                    ],
                    [
                        'company_id' => auth()->user()->company_id,
                        'branch_id' => auth()->user()->branch_id,
                        'batch_number' => $production->batch_number,
                        'sale_price' => $priceData['sale_price'],
                        'is_price_set' => $priceData['sale_price'] > 0,
                        'updated_by' => auth()->id(),
                    ]
                );
            }

            DB::commit();

            Log::info('Sale prices updated for production', [
                'production_id' => $productionId,
                'batch_number' => $production->batch_number,
                'prices_count' => count($validated['prices'])
            ]);

            return $this->sendSuccess('Sale prices updated successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating sale prices', [
                'production_id' => $productionId,
                'error' => $e->getMessage()
            ]);
            return $this->sendError('Failed to update sale prices: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Check if all prices are set for a production.
     */
    public function checkPricesSet($productionId)
    {
        try {
            $production = Production::findOrFail($productionId);
            
            if (!$production->filling_completed_at) {
                return $this->sendResponse([
                    'filling_completed' => false,
                    'all_prices_set' => false,
                    'message' => 'Filling stage not completed'
                ], 'Filling stage not completed');
            }

            $salePrices = BatchSalePrice::where('production_id', $productionId)->get();
            
            if ($salePrices->isEmpty()) {
                return $this->sendResponse([
                    'filling_completed' => true,
                    'all_prices_set' => false,
                    'prices_count' => 0,
                    'message' => 'No sale prices configured'
                ], 'No sale prices configured');
            }

            $allSet = $salePrices->every(fn($item) => $item->is_price_set);
            $setPricesCount = $salePrices->filter(fn($item) => $item->is_price_set)->count();

            return $this->sendResponse([
                'filling_completed' => true,
                'all_prices_set' => $allSet,
                'prices_count' => $salePrices->count(),
                'set_prices_count' => $setPricesCount,
                'message' => $allSet ? 'All prices configured' : 'Some prices not configured'
            ], $allSet ? 'All prices configured' : 'Some prices not configured');

        } catch (\Exception $e) {
            return $this->sendError('Failed to check prices: ' . $e->getMessage(), [], 500);
        }
    }

    /**
     * Extract capacity from notes field.
     * Example: "Packing: 5 kg × 4 BAG" -> 5
     */
    private function extractCapacityFromNotes($notes)
    {
        if (preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg/i', $notes, $matches)) {
            return floatval($matches[1]);
        }
        return 0;
    }

    /**
     * Extract number of units from notes field.
     * Example: "Packing: 5 kg × 4 BAG" -> 4
     */
    private function extractNumUnitsFromNotes($notes)
    {
        if (preg_match('/×\s*(\d+(?:\.\d+)?)\s*\w+/i', $notes, $matches)) {
            return intval($matches[1]);
        }
        return 0;
    }

    /**
     * Calculate cost per unit based on production costs.
     */
    private function calculateCostPerUnit($production, $item, $capacity, $numUnits)
    {
        // Get total production cost
        $totalProductionCost = $this->getProductionCost($production);
        
        // Get total filled quantity
        $totalFilledKg = $this->getTotalFilledKg($production->id);
        
        if ($totalFilledKg <= 0) {
            return 0;
        }

        // Calculate material cost per kg
        $materialCostPerKg = $totalProductionCost / $totalFilledKg;
        
        // Calculate material cost for this unit
        $materialCostPerUnit = $materialCostPerKg * $capacity;
        
        // Get packaging cost per unit
        $packagingCostPerUnit = $this->getPackagingCostPerUnit($item);
        
        // Total cost per unit
        return $materialCostPerUnit + $packagingCostPerUnit;
    }

    /**
     * Get total production cost (excluding filling materials).
     */
    private function getProductionCost($production)
    {
        $consumedItems = ItemConsumed::where('production_id', $production->id)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', false);
            })
            ->with(['material'])
            ->get();

        $totalCost = 0;
        foreach ($consumedItems as $item) {
            $unitPrice = 0;
            if (function_exists('getValuatedUnitPrice')) {
                $unitPrice = getValuatedUnitPrice($item->material_id, 'opening_price') ?? 0;
            }
            if ($unitPrice == 0 && $item->material) {
                $unitPrice = $item->material->opening_stock_unit_balance ?? 0;
            }
            $totalCost += floatval($item->consumed_quantity) * $unitPrice;
        }

        return $totalCost;
    }

    /**
     * Get total filled quantity in KG.
     */
    private function getTotalFilledKg($productionId)
    {
        $fillingItems = ItemConsumed::where('production_id', $productionId)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->get();

        $totalKg = 0;
        foreach ($fillingItems as $item) {
            $totalKg += floatval($item->consumed_quantity);
        }

        return $totalKg;
    }

    /**
     * Get packaging cost per unit.
     */
    private function getPackagingCostPerUnit($item)
    {
        if (!$item->material) {
            return 0;
        }

        if (function_exists('getValuatedUnitPrice')) {
            return getValuatedUnitPrice($item->material_id, 'opening_price') ?? 0;
        }

        return $item->material->opening_stock_unit_balance ?? 0;
    }
}
