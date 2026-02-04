<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\CostOptimization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\VersionIngredient;

class CostOptimizationController extends BaseAPIController
{
    /**
     * Validate product data quality for cost optimization
     */

    /**
     * Check data quality for all raw products
     * GET /api/cost-optimization/data-quality
     */
    public function checkDataQuality()
    {
        return $this->doDBTransaction(function () {
            $rawProducts = RawProduct::with('unit')
                ->select('id', 'title', 'opening_stock', 'opening_stock_unit_balance', 'retail_price', 'unit_id')
                ->get();

            $totalProducts = $rawProducts->count();
            $productsWithIssues = 0;
            $issuesSummary = [
                'missing_opening_stock' => 0,
                'missing_unit_balance' => 0,
                'missing_retail_price' => 0,
                'multiple_issues' => 0
            ];
            $detailedIssues = [];

            foreach ($rawProducts as $product) {
                $issues = $this->validateProductDataQuality($product);
                
                if (!empty($issues)) {
                    $productsWithIssues++;
                    
                    // Count specific issue types
                    foreach ($issues as $issue) {
                        if (str_contains($issue, 'opening stock')) {
                            $issuesSummary['missing_opening_stock']++;
                        }
                        if (str_contains($issue, 'unit balance')) {
                            $issuesSummary['missing_unit_balance']++;
                        }
                        if (str_contains($issue, 'retail price')) {
                            $issuesSummary['missing_retail_price']++;
                        }
                    }
                    
                    if (count($issues) > 1) {
                        $issuesSummary['multiple_issues']++;
                    }
                    
                    $detailedIssues[] = [
                        'id' => $product->id,
                        'name' => $product->title,
                        'opening_stock' => $product->opening_stock,
                        'opening_stock_unit_balance' => $product->opening_stock_unit_balance,
                        'retail_price' => $product->retail_price,
                        'unit' => $product->unit->short_name ?? 'N/A',
                        'issues' => $issues,
                        'reliable_data' => $this->hasReliableData($product)
                    ];
                }
            }

            $dataQualityScore = $totalProducts > 0 ? 
                round((($totalProducts - $productsWithIssues) / $totalProducts) * 100, 2) : 100;

            return [
                'summary' => [
                    'total_products' => $totalProducts,
                    'products_with_issues' => $productsWithIssues,
                    'products_reliable' => $totalProducts - $productsWithIssues,
                    'data_quality_score' => $dataQualityScore,
                    'quality_status' => $dataQualityScore >= 90 ? 'excellent' : 
                                      ($dataQualityScore >= 70 ? 'good' : 
                                      ($dataQualityScore >= 50 ? 'fair' : 'poor'))
                ],
                'issues_breakdown' => $issuesSummary,
                'recommendations' => [
                    'priority_actions' => [
                        'Update opening stock values for products with zero stock',
                        'Set retail prices for products without pricing data',
                        'Verify opening stock unit balance calculations'
                    ],
                    'impact' => 'Improving data quality will enhance cost optimization accuracy and reduce false savings calculations.'
                ],
                'detailed_issues' => $detailedIssues
            ];
        }, 'Data Quality Check Completed', 'Data Quality Check Failed');
    }

    private function validateProductDataQuality($product)
    {
        $issues = [];
        
        // Check if opening stock is zero or negative
        if ($product->opening_stock <= 0) {
            $issues[] = 'missing_opening_stock';
        }
        
        // Check if opening stock unit balance is zero when opening stock exists
        if ($product->opening_stock > 0 && $product->opening_stock_unit_balance <= 0) {
            $issues[] = 'missing_opening_price';
        }
        
        // Check if retail price is missing as fallback
        if ($product->opening_stock <= 0 && $product->retail_price <= 0) {
            $issues[] = 'missing_retail_price';
        }
        
        return $issues;
    }
    
    /**
     * Check if product has sufficient data for reliable optimization
     */
    private function hasReliableData($product)
    {
        // Product has reliable data if:
        // 1. Has opening stock with valid price, OR
        // 2. Has retail price as fallback
        return ($product->opening_stock > 0 && $product->opening_stock_unit_balance > 0) || 
               ($product->retail_price > 0);
    }
    /**
     * List formulas with optimization opportunities
     * GET /cost-optimization
     */
    // public function index()
    // {
    //     return $this->doDBTransaction(function () {
    //         $formulas = ProductAssembly::with(['productAssemblyItems.product'])
    //             ->where('status', '!=', 'archived')
    //             ->get();

    //         $optimizationData = [];
    //         $totalPotentialSavings = 0;
    //         $formulasWithOpportunities = 0;
    //         $totalDataQualityIssues = 0;

    //         foreach ($formulas as $formula) {
    //             $currentTotalCost = 0;
    //             $optimizedTotalCost = 0;
    //             $itemsWithDifferences = 0;
    //             $itemsWithDataIssues = 0;
    //             $dataQualityWarnings = [];

    //             foreach ($formula->productAssemblyItems as $item) {
    //                 $currentCost = $item->cost;
    //                 $validatedPrice = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                    
    //                 // Check data quality for this product
    //                 $product = $item->product;
    //                 $dataIssues = $this->validateProductDataQuality($product);
    //                 $hasReliableData = $this->hasReliableData($product);
                    
    //                 if (!empty($dataIssues)) {
    //                     $itemsWithDataIssues++;
    //                     $dataQualityWarnings[] = [
    //                         'product_name' => $product->title,
    //                         'product_id' => $product->id,
    //                         'issues' => $dataIssues,
    //                         'reliable_data' => $hasReliableData
    //                     ];
    //                 }
                    
    //                 $currentTotalCost += $currentCost * $item->quantity;
    //                 $optimizedTotalCost += $validatedPrice * $item->quantity;
                    
    //                 if (abs($validatedPrice - $currentCost) > 0.01) {
    //                     $itemsWithDifferences++;
    //                 }
    //             }
                
    //             if ($itemsWithDataIssues > 0) {
    //                 $totalDataQualityIssues++;
    //             }

    //             $potentialSavings = $currentTotalCost - $optimizedTotalCost;
    //             $savingsPercentage = $currentTotalCost > 0 ? ($potentialSavings / $currentTotalCost) * 100 : 0;
                
    //             if ($itemsWithDifferences > 0) {
    //                 $formulasWithOpportunities++;
    //                 $totalPotentialSavings += $potentialSavings;
    //             }

    //             // Determine reliability status
    //             $reliabilityStatus = 'reliable';
    //             if ($itemsWithDataIssues > 0) {
    //                 $unreliableItems = array_filter($dataQualityWarnings, function($warning) {
    //                     return !$warning['reliable_data'];
    //                 });
    //                 $reliabilityStatus = count($unreliableItems) > 0 ? 'unreliable' : 'partial';
    //             }
                
    //             $optimizationData[] = [
    //                 'id' => $formula->id,
    //                 'formula_code' => $formula->formula_code,
    //                 'formula_name' => $formula->formula_name,
    //                 'version' => $formula->version ?? '1.0',
    //                 'current_total_cost' => round($currentTotalCost, 2),
    //                 'optimized_total_cost' => round($optimizedTotalCost, 2),
    //                 'potential_savings' => round($potentialSavings, 2),
    //                 'savings_percentage' => round($savingsPercentage, 2),
    //                 'items_count' => $formula->productAssemblyItems->count(),
    //                 'items_with_differences' => $itemsWithDifferences,
    //                 'items_with_data_issues' => $itemsWithDataIssues,
    //                 'data_reliability' => $reliabilityStatus,
    //                 'data_quality_warnings' => $dataQualityWarnings,
    //                 'status' => $itemsWithDifferences > 0 ? 'optimization_available' : 'optimized',
    //                 'last_updated' => $formula->updated_at->toISOString()
    //             ];
    //         }

    //         // Filter only formulas with optimization opportunities
    //         $formulasWithOpportunities = array_filter($optimizationData, function($formula) {
    //             return $formula['status'] === 'optimization_available';
    //         });

    //         return [
    //             'data' => array_values($formulasWithOpportunities),
    //             'summary' => [
    //                 'total_formulas' => $formulas->count(),
    //                 'formulas_with_opportunities' => count($formulasWithOpportunities),
    //                 'total_potential_savings' => round($totalPotentialSavings, 2),
    //                 'formulas_with_data_issues' => $totalDataQualityIssues,
    //                 'data_quality_status' => $totalDataQualityIssues > 0 ? 'issues_detected' : 'good'
    //             ],
    //             'warnings' => $totalDataQualityIssues > 0 ? [
    //                 'message' => 'Some formulas have data quality issues that may affect optimization accuracy.',
    //                 'recommendation' => 'Review products with missing opening stock or retail prices for more reliable results.',
    //                 'affected_formulas' => $totalDataQualityIssues
    //             ] : null
    //         ];
    //     }, 'Cost Optimization List Retrieved', 'Cost Optimization List Retrieval Failed');
    // }

     /**
     * Display formulations for cost optimization
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\View\View
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $query = $this->getFormulationsQuery();
            
            // Apply filters if provided
            if ($request->has('search') && !empty($request->search)) {
                $searchTerm = $request->search;
                $query->where(function($q) use ($searchTerm) {
                    $q->where('formulations.formula_name', 'LIKE', "%{$searchTerm}%")
                      ->orWhere('formulations.type', 'LIKE', "%{$searchTerm}%");
                });
            }
            
            if ($request->has('type') && !empty($request->type)) {
                $query->where('formulations.type', $request->type);
            }
            
            // Order by optimization potential (highest first)
            $query->orderBy('formulations.formula_name');
            
            $formulations = $query->paginate(15);
            
            // Calculate additional metrics for each formulation
            $transformedItems = collect($formulations->items())->map(function ($formulation) {
                return $this->enhanceFormulationData($formulation);
            });
            
            // Create new paginator with transformed items
            $formulations = new \Illuminate\Pagination\LengthAwarePaginator(
                $transformedItems,
                $formulations->total(),
                $formulations->perPage(),
                $formulations->currentPage(),
                ['path' => request()->url(), 'pageName' => 'page']
            );
            
            // Get summary statistics
            $summary = $this->getCostOptimizationSummary();
            
            if ($request->expectsJson()) {
                return [
                    'success' => true,
                    'data' => $formulations,
                    'summary' => $summary
                ];
            }
            
            return view('cost-optimization.index', compact('formulations', 'summary'));
            
        }, 'Cost Optimization Data Retrieved', 'Cost Optimization Data Retrieval Failed');
    }

    /**
     * Enhance formulation data with optimization metrics
     * 
     * @param object $formulation
     * @return object
     */
    private function enhanceFormulationData($formulation)
    {
        // Get current version ingredients
        $ingredients = VersionIngredient::where('version_id', $formulation->current_version_id)
            ->with('rawProduct:id,title,unit_id')
            ->get();
        
        $optimizedCost = 0;
        $optimizationOpportunities = [];
        
        foreach ($ingredients as $ingredient) {
            // Get current valuated price using your existing helper
            $currentValuatedPrice = getValuatedUnitPrice($ingredient->raw_product_id);
            $optimizedIngredientCost = $ingredient->quantity * $currentValuatedPrice;
            $optimizedCost += $optimizedIngredientCost;
            
            // Check if there's a significant price difference
            $currentIngredientCost = $ingredient->cost ?? 0;
            $priceDifference = $optimizedIngredientCost - $currentIngredientCost;
            
            if (abs($priceDifference) > 0.01) { // Threshold for optimization
                $optimizationOpportunities[] = [
                    'material_id' => $ingredient->raw_product_id,
                    'material_name' => $ingredient->rawProduct->name,
                    'quantity' => $ingredient->quantity,
                    'unit' => $ingredient->unit,
                    'current_cost' => $currentIngredientCost,
                    'optimized_cost' => $optimizedIngredientCost,
                    'difference' => $priceDifference,
                    'percentage_change' => $currentIngredientCost > 0 
                        ? (($priceDifference / $currentIngredientCost) * 100) 
                        : 0
                ];
            }
        }
        
        // Add calculated fields
        $formulation->optimized_material_cost = $optimizedCost;
        $formulation->cost_difference = $optimizedCost - ($formulation->current_material_cost ?? 0);
        $formulation->optimization_percentage = ($formulation->current_material_cost ?? 0) > 0 
            ? (($formulation->cost_difference / $formulation->current_material_cost) * 100) 
            : 0;
        $formulation->ingredients_count = $ingredients->count();
        $formulation->optimization_opportunities = $optimizationOpportunities;
        $formulation->has_optimization_potential = count($optimizationOpportunities) > 0;
        
        // Calculate new total cost with optimization
        $formulation->optimized_total_cost = $optimizedCost + 
            ($formulation->labor_cost ?? 0) + 
            ($formulation->overhead_cost ?? 0);
        
        $formulation->total_cost_difference = $formulation->optimized_total_cost - 
            ($formulation->current_total_cost ?? 0);
        
        return $formulation;
    }

     /**
     * Get summary statistics for cost optimization
     * 
     * @return array
     */
    private function getCostOptimizationSummary()
    {
        $totalFormulations = Formulation::where('is_active', true)->count();
        
        // Get formulations with optimization potential
        $query = $this->getFormulationsQuery();
        $allFormulations = $query->get();
        
        $totalCurrentCost = 0;
        $totalOptimizedCost = 0;
        $formulationsWithOpportunities = 0;
        
        foreach ($allFormulations as $formulation) {
            $enhanced = $this->enhanceFormulationData($formulation);
            $totalCurrentCost += $enhanced->current_material_cost ?? 0;
            $totalOptimizedCost += $enhanced->optimized_material_cost ?? 0;
            
            if ($enhanced->has_optimization_potential) {
                $formulationsWithOpportunities++;
            }
        }
        
        $totalSavingsPotential = $totalOptimizedCost - $totalCurrentCost;
        $averageSavingsPercentage = $totalCurrentCost > 0 
            ? (($totalSavingsPotential / $totalCurrentCost) * 100) 
            : 0;
        
        return [
            'total_formulations' => $totalFormulations,
            'formulations_with_opportunities' => $formulationsWithOpportunities,
            'total_current_cost' => round($totalCurrentCost, 2),
            'total_optimized_cost' => round($totalOptimizedCost, 2),
            'total_savings_potential' => round($totalSavingsPotential, 2),
            'average_savings_percentage' => round($averageSavingsPercentage, 2),
            'optimization_coverage' => $totalFormulations > 0 
                ? round(($formulationsWithOpportunities / $totalFormulations) * 100, 1) 
                : 0
        ];
    }

    /**
     * Build the base query for formulations with cost data
     * 
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function getFormulationsQuery()
    {
        return Formulation::select([
                'formulations.id',
                'formulations.formula_name',
                'formulations.formula_code',
                'formulations.type',
                'formulations.created_at',
                'fv.id as current_version_id',
                'fv.version_number',
                'fv.created_at as version_created_at',
                'vc.material_cost as current_material_cost',
                'vc.labor_cost',
                'vc.overhead_cost',
                'vc.total_cost as current_total_cost',
                'vc.cost_per_unit',
                'vc.batch_size',
                'vc.currency',
                'vc.calculated_at as cost_calculated_at'
            ])
            ->join('formulation_versions as fv', function($join) {
                $join->on('formulations.id', '=', 'fv.formulation_id')
                     ->where('fv.is_current', true);
            })
            ->leftJoin('version_costs as vc', 'fv.id', '=', 'vc.version_id')
            ->where('formulations.is_active', true);
    }

    /**
     * Formula cost analysis (detail view)
     * GET /cost-optimization/analysis/{formula_id}
     */
    public function analysis($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $formula = ProductAssembly::with(['productAssemblyItems.product'])
                ->findOrFail($formulaId);

            $items = [];
            $totalCurrentCost = 0;
            $totalValidatedCost = 0;
            $itemsWithDifferences = 0;
            $itemsWithDataIssues = 0;
            $potentialSavings = 0;
            $potentialIncrease = 0;
            $dataQualityWarnings = [];

            foreach ($formula->productAssemblyItems as $item) {
                $currentCost = $item->cost;
                $validatedPrice = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                $difference = $validatedPrice - $currentCost;
                $percentageDiff = $currentCost > 0 ? ($difference / $currentCost) * 100 : 0;
                
                // Check data quality for this product
                $product = $item->product;
                $dataIssues = $this->validateProductDataQuality($product);
                $hasReliableData = $this->hasReliableData($product);
                
                if (!empty($dataIssues)) {
                    $itemsWithDataIssues++;
                    $dataQualityWarnings[] = [
                        'product_name' => $product->title,
                        'product_id' => $product->id,
                        'issues' => $dataIssues,
                        'reliable_data' => $hasReliableData
                    ];
                }
                
                $currentTotal = $currentCost * $item->quantity;
                $validatedTotal = $validatedPrice * $item->quantity;
                
                $totalCurrentCost += $currentTotal;
                $totalValidatedCost += $validatedTotal;
                
                if (abs($difference) > 0.01) {
                    $itemsWithDifferences++;
                    if ($difference < 0) {
                        $potentialSavings += abs($difference * $item->quantity);
                    } else {
                        $potentialIncrease += $difference * $item->quantity;
                    }
                }

                $items[] = [
                    'id' => $item->id,
                    'item_id' => $item->raw_product_id,
                    'item_name' => $item->product->title ?? 'Unknown',
                    'quantity' => $item->quantity,
                    'unit' => $item->product->unit->short_name ?? '',
                    'current_cost' => round($currentCost, 2),
                    'validated_price' => round($validatedPrice, 2),
                    'difference' => round($difference, 2),
                    'percentage_diff' => round($percentageDiff, 2),
                    'status' => $difference < -0.01 ? 'lower' : ($difference > 0.01 ? 'higher' : 'same'),
                    'impact' => $difference < -0.01 ? 'positive' : ($difference > 0.01 ? 'negative' : 'neutral'),
                    'data_quality' => [
                        'issues' => $dataIssues,
                        'reliable_data' => $hasReliableData,
                        'has_opening_stock' => $product->opening_stock > 0,
                        'has_retail_price' => $product->retail_price > 0
                    ],
                    'last_price_update' => $item->updated_at->toISOString()
                ];
            }

            $totalDifference = $totalValidatedCost - $totalCurrentCost;
            $totalPercentageDiff = $totalCurrentCost > 0 ? ($totalDifference / $totalCurrentCost) * 100 : 0;

            return [
                'data' => [
                    'formula_id' => $formula->id,
                    'formula_code' => $formula->formula_code,
                    'formula_name' => $formula->formula_name,
                    'version' => $formula->version ?? '1.0',
                    'items' => $items,
                    'summary' => [
                        'total_current_cost' => round($totalCurrentCost, 2),
                        'total_validated_cost' => round($totalValidatedCost, 2),
                        'total_difference' => round($totalDifference, 2),
                        'total_percentage_diff' => round($totalPercentageDiff, 2),
                        'items_with_differences' => $itemsWithDifferences,
                        'items_with_data_issues' => $itemsWithDataIssues,
                        'potential_savings' => round($potentialSavings, 2),
                        'potential_increase' => round($potentialIncrease, 2),
                        'data_reliability' => $itemsWithDataIssues > 0 ? 'partial' : 'reliable'
                    ],
                    'data_quality_warnings' => $dataQualityWarnings,
                    'warnings' => $itemsWithDataIssues > 0 ? [
                        'message' => 'Some items have data quality issues that may affect optimization accuracy.',
                        'recommendation' => 'Update opening stock values or retail prices for more reliable results.',
                        'affected_items' => $itemsWithDataIssues
                    ] : null
                ]
            ];
        }, 'Cost Analysis Retrieved', 'Cost Analysis Retrieval Failed');
    }

    /**
     * Optimize formula (single)
     * POST /cost-optimization/optimize/{formula_id}
     */
    public function optimize($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $formula = ProductAssembly::with(['productAssemblyItems'])
                ->findOrFail($formulaId);

            $updatedItems = [];
            $skippedItems = [];
            $totalOldCost = 0;
            $totalNewCost = 0;
            $itemsOptimized = [];
            $itemsSkipped = 0;

            foreach ($formula->productAssemblyItems as $item) {
                $oldCost = $item->cost;
                $newCost = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                
                // Check data quality before optimization
                $product = $item->product;
                $hasReliableData = $this->hasReliableData($product);
                $dataIssues = $this->validateProductDataQuality($product);
                
                $totalOldCost += $oldCost * $item->quantity;
                $totalNewCost += $newCost * $item->quantity;

                if (abs($newCost - $oldCost) > 0.01) {
                    if (!$hasReliableData) {
                        // Skip optimization for items with unreliable data
                        $itemsSkipped++;
                        $skippedItems[] = [
                            'id' => $item->id,
                            'raw_product_name' => $product->title ?? 'Unknown',
                            'reason' => 'Insufficient data quality',
                            'issues' => $dataIssues,
                            'old_cost' => $oldCost,
                            'new_cost' => $newCost,
                            'quantity' => $item->quantity
                        ];
                        continue;
                    }
                    
                    $item->update([
                        'cost' => $newCost,
                        'total' => $newCost * $item->quantity
                    ]);

                    $itemsOptimized[] = $item->id;
                    $updatedItems[] = [
                        'id' => $item->id,
                        'raw_product_name' => $item->product->title ?? 'Unknown',
                        'old_cost' => $oldCost,
                        'new_cost' => $newCost,
                        'quantity' => $item->quantity,
                        'old_total' => $oldCost * $item->quantity,
                        'new_total' => $newCost * $item->quantity
                    ];
                }
            }

            $savingsAmount = $totalOldCost - $totalNewCost;

            // Log optimization
            CostOptimization::create([
                'formula_id' => $formula->id,
                'type' => 'update',
                'version' => $formula->version,
                'items_optimized' => $itemsOptimized,
                'savings_amount' => $savingsAmount,
                'created_by' => Auth::id()
            ]);

            // Record activity
            $this->recordActivity($formula, 'Formula optimized: ' . $formula->formula_name, EventTypeEnum::UPDATED->value);

            return [
                'formula_id' => $formula->id,
                'formula_name' => $formula->formula_name,
                'total_old_cost' => round($totalOldCost, 2),
                'total_new_cost' => round($totalNewCost, 2),
                'savings_amount' => round($savingsAmount, 2),
                'items_optimized' => count($itemsOptimized),
                'items_skipped' => $itemsSkipped,
                'updated_items' => $updatedItems,
                'skipped_items' => $skippedItems,
                'warnings' => $itemsSkipped > 0 ? [
                    'message' => 'Some items were skipped due to data quality issues.',
                    'recommendation' => 'Update opening stock values or retail prices for skipped items.',
                    'skipped_count' => $itemsSkipped
                ] : null
            ];
        }, 'Formula Optimized Successfully', 'Formula Optimization Failed');
    }

    /**
     * Bulk optimize multiple formulas
     * POST /cost-optimization/bulk-optimize
     */
    public function bulkOptimize(Request $request)
    {
        $request->validate([
            'formula_ids' => 'required|array',
            'formula_ids.*' => 'required|exists:product_assemblies,id'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $results = [];
            $totalSavings = 0;
            $totalSkippedItems = 0;
            $formulasWithDataIssues = 0;
            $allSkippedItems = [];

            foreach ($request->formula_ids as $formulaId) {
                $formula = ProductAssembly::with(['productAssemblyItems.product'])
                    ->findOrFail($formulaId);

                $totalOldCost = 0;
                $totalNewCost = 0;
                $itemsOptimized = [];
                $skippedItems = [];
                $itemsSkipped = 0;

                foreach ($formula->productAssemblyItems as $item) {
                    $oldCost = $item->cost;
                    $newCost = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                    
                    // Check data quality before optimization
                    $product = $item->product;
                    $hasReliableData = $this->hasReliableData($product);
                    $dataIssues = $this->validateProductDataQuality($product);
                    
                    $totalOldCost += $oldCost * $item->quantity;
                    $totalNewCost += $newCost * $item->quantity;

                    if (abs($newCost - $oldCost) > 0.01) {
                        if (!$hasReliableData) {
                            // Skip optimization for items with unreliable data
                            $itemsSkipped++;
                            $skippedItems[] = [
                                'id' => $item->id,
                                'raw_product_name' => $product->title ?? 'Unknown',
                                'reason' => 'Insufficient data quality',
                                'issues' => $dataIssues,
                                'old_cost' => $oldCost,
                                'new_cost' => $newCost,
                                'quantity' => $item->quantity
                            ];
                            continue;
                        }
                        
                        $item->update([
                            'cost' => $newCost,
                            'total' => $newCost * $item->quantity
                        ]);
                        $itemsOptimized[] = $item->id;
                    }
                }

                if ($itemsSkipped > 0) {
                    $formulasWithDataIssues++;
                    $totalSkippedItems += $itemsSkipped;
                    $allSkippedItems = array_merge($allSkippedItems, $skippedItems);
                }

                $savingsAmount = $totalOldCost - $totalNewCost;
                $totalSavings += $savingsAmount;

                // Log optimization
                CostOptimization::create([
                    'formula_id' => $formula->id,
                    'type' => 'update',
                    'version' => $formula->version,
                    'items_optimized' => $itemsOptimized,
                    'savings_amount' => $savingsAmount,
                    'created_by' => Auth::id()
                ]);

                // Record activity
                $this->recordActivity($formula, 'Formula bulk optimized: ' . $formula->formula_name, EventTypeEnum::UPDATED->value);

                $results[] = [
                    'formula_id' => $formula->id,
                    'formula_name' => $formula->formula_name,
                    'total_old_cost' => round($totalOldCost, 2),
                    'total_new_cost' => round($totalNewCost, 2),
                    'savings_amount' => round($savingsAmount, 2),
                    'items_optimized' => count($itemsOptimized),
                    'items_skipped' => $itemsSkipped,
                    'skipped_items' => $skippedItems
                ];
            }

            return [
                'optimized_formulas' => count($results),
                'total_savings' => round($totalSavings, 2),
                'results' => $results,
                'summary' => [
                    'formulas_with_data_issues' => $formulasWithDataIssues,
                    'total_skipped_items' => $totalSkippedItems
                ],
                'warnings' => $totalSkippedItems > 0 ? [
                    'message' => 'Some items were skipped during bulk optimization due to data quality issues.',
                    'recommendation' => 'Update opening stock values or retail prices for skipped items to improve optimization coverage.',
                    'affected_formulas' => $formulasWithDataIssues,
                    'total_skipped_items' => $totalSkippedItems
                ] : null,
                'skipped_items_details' => $totalSkippedItems > 0 ? $allSkippedItems : null
            ];
        }, 'Bulk Optimization Completed', 'Bulk Optimization Failed');
    }

    /**
     * Apply optimization (update or new version)
     * POST /cost-optimization/replace
     */
    public function replace(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:product_assemblies,id',
            'type' => 'required|in:update,new_version',
            'version' => 'required_if:type,new_version|string|max:50',
            'items' => 'array',
            'items.*' => 'exists:product_assembly_items,id',
            'dry_run' => 'boolean'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $formula = ProductAssembly::with(['productAssemblyItems'])
                ->findOrFail($request->formula_id);

            $isDryRun = $request->dry_run ?? false;
            $targetItems = $request->items ?? $formula->productAssemblyItems->pluck('id')->toArray();
            $replacements = [];
            $appliedToFormulaId = $formula->id;

            // Check if new version is needed and validate version
            if ($request->type === 'new_version') {
                $existingVersion = ProductAssembly::where('formula_name', $formula->formula_name)
                    ->where('version', $request->version)
                    ->where('id', '!=', $formula->id)
                    ->exists();

                if ($existingVersion) {
                    throw new \Exception('Version ' . $request->version . ' already exists for this formula.');
                }

                if (!$isDryRun) {
                    // Clone formula for new version
                    $newFormula = $formula->replicate();
                    $newFormula->version = $request->version;
                    $newFormula->save();
                    $appliedToFormulaId = $newFormula->id;

                    // Clone items
                    foreach ($formula->productAssemblyItems as $item) {
                        $newItem = $item->replicate();
                        $newItem->product_assembly_id = $newFormula->id;
                        $newItem->save();
                    }

                    $formula = $newFormula->load('productAssemblyItems');
                }
            }

            // Apply optimizations
            $itemsOptimized = [];
            $totalSavings = 0;

            foreach ($formula->productAssemblyItems as $item) {
                if (in_array($item->id, $targetItems) || 
                    ($request->type === 'new_version' && in_array($item->raw_product_id, 
                        $formula->productAssemblyItems->whereIn('id', $targetItems)->pluck('raw_product_id')->toArray()))) {
                    
                    $oldCost = $item->cost;
                    $newCost = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                    
                    if (abs($newCost - $oldCost) > 0.01) {
                        $savingsPerItem = ($oldCost - $newCost) * $item->quantity;
                        $totalSavings += $savingsPerItem;

                        if (!$isDryRun) {
                            $item->update([
                                'cost' => $newCost,
                                'total' => $newCost * $item->quantity
                            ]);
                            $itemsOptimized[] = $item->id;
                        }

                        $replacements[] = [
                            'raw_material_id' => $item->raw_product_id,
                            'from' => round($oldCost, 2),
                            'to' => round($newCost, 2),
                            'status' => $isDryRun ? 'preview' : 'updated'
                        ];
                    }
                }
            }

            if (!$isDryRun && !empty($itemsOptimized)) {
                // Log optimization
                CostOptimization::create([
                    'formula_id' => $appliedToFormulaId,
                    'type' => $request->type,
                    'version' => $request->type === 'new_version' ? $request->version : $formula->version,
                    'items_optimized' => $itemsOptimized,
                    'savings_amount' => $totalSavings,
                    'created_by' => Auth::id()
                ]);

                // Record activity
                $this->recordActivity($formula, 'Cost optimization applied: ' . $formula->formula_name, EventTypeEnum::UPDATED->value);
            }

            return [
                'applied_to_formula_id' => $appliedToFormulaId,
                'type' => $request->type,
                'version' => $request->type === 'new_version' ? $request->version : $formula->version,
                'dry_run' => $isDryRun,
                'total_savings' => round($totalSavings, 2),
                'replacements' => $replacements
            ];
        }, $request->dry_run ? 'Optimization Preview Generated' : 'Optimization Applied Successfully', 'Optimization Application Failed');
    }

    /**
     * Validate formula version
     * POST /formula/validate-version
     */
    public function validateVersion(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:product_assemblies,id',
            'version' => 'required|string|max:50'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $formula = ProductAssembly::findOrFail($request->formula_id);
            
            $existingVersion = ProductAssembly::where('formula_name', $formula->formula_name)
                ->where('version', $request->version)
                ->where('id', '!=', $formula->id)
                ->exists();

            return [
                'is_valid' => !$existingVersion,
                'message' => $existingVersion ? 'Version already exists' : 'Version is available'
            ];
        }, 'Version Validation Completed', 'Version Validation Failed');
    }

    /**
     * List formula versions
     * GET /formula/{formula_id}/versions
     */
    public function listVersions($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $formula = ProductAssembly::findOrFail($formulaId);
            
            $versions = ProductAssembly::where('formula_name', $formula->formula_name)
                ->where('status', '!=', 'archived')
                ->orderBy('version')
                ->pluck('version')
                ->filter()
                ->values()
                ->toArray();

            return [
                'data' => $versions
            ];
        }, 'Formula Versions Retrieved', 'Formula Versions Retrieval Failed');
    }

    /**
     * Get validated price of raw material
     * GET /raw-material/{id}/validated-price
     */
    public function getValidatedPrice($rawMaterialId)
    {
        return $this->doDBTransaction(function () use ($rawMaterialId) {
            $rawProduct = RawProduct::findOrFail($rawMaterialId);
            $validatedPrice = getValuatedUnitPrice($rawMaterialId, 'opening_price');

            return [
                'item_id' => $rawProduct->id,
                'validated_price' => round($validatedPrice, 2),
                'valuation_method' => $rawProduct->valuation_method ?? 'Average',
                'last_updated' => $rawProduct->updated_at->toISOString(),
                'source' => 'calculated_from_grn'
            ];
        }, 'Validated Price Retrieved', 'Validated Price Retrieval Failed');
    }
}
