<?php

namespace App\Http\Controllers\API\Reporting;

use App\Enums\PurchaseTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\Production;
use App\Models\PipelineStage;
use App\Models\Workflow;
use App\Models\WorkflowFillingDetail;
use App\Models\Purchase\DebitNoteItem;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\GoodReceiveNoteItem;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\SaleInvoiceItem;
use App\Models\Warehouse\ProductStock;
use App\Models\ItemConsumed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InventoryReportController extends BaseAPIController
{
    public function stockReport()
    {
        return $this->doDBTransaction(
            function () {
                $rawProducts = RawProduct::with('unit', 'subUnit', 'thumbnail')->get();
                $goodReceiveNotes = GoodReceiveNote::all();
                foreach ($goodReceiveNotes as $goodReceiveNote) {
                    if ($goodReceiveNote->type == PurchaseTypeEnum::MATERIAL) {
                        $goodReceiveNote->items = $goodReceiveNote->rawProducts;
                    } else {
                        $goodReceiveNote->items = $goodReceiveNote->serviceItems;
                    }
//            $goodReceiveNote->items = $goodReceiveNote->rawProducts;
                }
                $productions = Production::with('productionItems', 'productAssembly')->get();

                foreach ($rawProducts as $rawProduct) {
                    $rawProduct->total_purchases = $rawProduct->opening_stock;
                    $rawProduct->main_uom = $rawProduct->unit->short_name;
                    $rawProduct->sub_uom = $rawProduct->subUnit->short_name;
                    $rawProduct->product = $rawProduct->title . ' (' . $rawProduct->item_code . ')';
                    
                    // Calculate total purchases from GRN
                    foreach ($goodReceiveNotes as $goodReceiveNote) {
                        foreach ($goodReceiveNote->items as $item) {
                            if ($item->raw_product_id == $rawProduct->id)
                                $rawProduct->total_purchases += $item->received_quantity;
                        }
                    }
                    
                    $rawProduct->used_stock = 0;
                    $rawProduct->sale_stock = 0;
                    
                    // Calculate used stock from production
                    foreach ($productions as $production) {
                        foreach ($production->productionItems as $item) {
                            if ($item->raw_product_id == $rawProduct->id) {
                                $rawProduct->used_stock += $item->quantity * $production->no_of_quantity;
                            }
                        }
                    }
                    
                    // Calculate available stock using actual ProductStock data
                    // This matches the RawProduct model's getStockQuantityAttribute() calculation
                    $rawProduct->available_stock = ProductStock::query()
                        ->where('raw_product_id', $rawProduct->id)
                        ->sum('quantity');
                }
                return $rawProducts;
            },
            'Stock Report fetched successfully.',
            'Failed to fetch Stock Report.'
        );
    }

    public function finishGoodsStock(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $reportType = $request->input('report_type', 'production');
            
            if ($reportType === 'production') {
                return $this->getProductionReport($request);
            } elseif ($reportType === 'filling') {
                return $this->getFillingReport($request);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Invalid report type',
                'data' => []
            ]);
        }, 'Finish Goods Stock Report fetched successfully.', 'Failed to fetch Finish Goods Stock Report.');
    }

    /**
     * Print finish goods stock report
     * Returns data optimized for print layout with specific frontend requirements
     */
    public function finishGoodsStockPrint(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $reportType = $request->input('report_type', 'production');
            
            // Get the report data using existing methods
            if ($reportType === 'production') {
                $data = $this->getProductionReport($request);
            } elseif ($reportType === 'filling') {
                $data = $this->getFillingReport($request);
            } elseif ($reportType === 'all') {
                // Get both production and filling data
                $productionData = $this->getProductionReport($request);
                $fillingData = $this->getFillingReport($request);
                $data = $productionData->concat($fillingData);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid report type',
                    'data' => []
                ]);
            }

            // Format data for print response with exact frontend structure
            $printData = $data->map(function($item) use ($reportType) {
                // Build the base structure
                $printItem = [
                    'report_type' => $reportType,
                    'batch_number' => $item['batch_number'],
                    'created_date' => $item['created_at'], // Use full datetime for ISO format
                    'product_assembly' => [
                        'formula_name' => $item['product_assembly']['formula_name'] ?? 'Unknown Product',
                        'color_code' => $item['product_assembly']['color_code'] ?? null
                    ],
                    'totalProduced' => (string) ($item['totalProduced'] ?? $item['quantity'] ?? 0),
                    'unit_cost' => (string) ($item['unit_cost'] ?? $item['unit_price'] ?? 0),
                    'batch_total_cost' => (string) ($item['batch_total_cost'] ?? 0)
                ];

                // Add production-specific fields
                if ($reportType === 'production' || $reportType === 'all') {
                    $printItem['totalUsedOrFilled'] = (string) ($item['totalUsedOrFilled'] ?? 0);
                    $printItem['remainingQty'] = (string) ($item['remainingQty'] ?? 0);
                    
                    // Add product info for production report
                    if (isset($item['product'])) {
                        $printItem['product'] = [
                            'title' => $item['product']['title'] ?? 'Unknown Product'
                        ];
                    }
                }

                // Add filling-specific fields
                if ($reportType === 'filling' || $reportType === 'all') {
                    $printItem['filled_items'] = $this->getFilledItemsForPrint($item['batch_number'] ?? '');
                    $printItem['stock_display'] = $this->getStockDisplay($item);
                }

                return $printItem;
            });

            return $printData->values();
        }, 'Finish goods stock report retrieved successfully', 'Failed to retrieve finish goods stock report');
    }

    /**
     * Get filled items for a batch (for filling report)
     */
    private function getFilledItemsForPrint($batchNumber)
    {
        if (empty($batchNumber)) {
            return [];
        }

        // Get the production for this batch
        $production = Production::where('batch_number', $batchNumber)->first();
        if (!$production) {
            return [];
        }

        // Get filling workflow
        $fillingWorkflow = Workflow::where('source_type', 'App\Models\Manufacturing\Production')
            ->where('source_id', $production->id)
            ->whereHas('pipelineStage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->first();

        if (!$fillingWorkflow) {
            return [];
        }

        // Get consumed items for filling workflow (packaging materials)
        $consumedItems = ItemConsumed::with(['material'])
            ->where('production_id', $production->id)
            ->where('workflow_id', $fillingWorkflow->id)
            ->where('is_formula_item', false)
            ->get();

        $filledItems = [];
        foreach ($consumedItems as $consumed) {
            // Parse details from notes: "Packing: 2 kg × 1 DRUM"
            $kgPerDrum = 0;
            $numDrums = 0;
            $capacityPerUnit = '';
            $capacityUnit = '';
            
            if ($consumed->notes && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg\s*×\s*(\d+(?:\.\d+)?)\s*DRUM/i', $consumed->notes, $matches)) {
                $kgPerDrum = floatval($matches[1]);
                $numDrums = intval($matches[2]);
            }

            // Extract capacity info from material title if available
            if ($consumed->material && preg_match('/(\d+(?:\.\d+)?)\s*(LTR|KG|ML|G)/i', $consumed->material->title, $matches)) {
                $capacityPerUnit = $matches[1];
                $capacityUnit = $matches[2];
            }

            $filledItems[] = [
                'material_name' => $consumed->material ? $consumed->material->title : 'Unknown Material',
                'kg_per_drum' => $kgPerDrum,
                'num_drums' => $numDrums,
                'capacity_per_unit' => $capacityPerUnit,
                'capacity_unit' => $capacityUnit
            ];
        }

        return $filledItems;
    }

    /**
     * Get stock display text for filling report
     */
    private function getStockDisplay($item)
    {
        $quantity = $item['quantity'] ?? 0;
        return $quantity > 0 ? "{$quantity} items available" : "Out of stock";
    }

    private function getProductionReport($request)
    {
        // ✅ FIX: Show productions that are either:
        // 1. Completed status, OR
        // 2. Have show_in_finished_goods = true (set when Produced Goods stage is completed)
        // This ensures productions appear in finished goods report after the produced goods stage
        // even if they haven't completed all stages (like filling)
        $query = Production::with(['formulation.colorCode', 'productAssembly.colorCode'])
            ->where(function($q) {
                $q->where('status', 'Completed')
                  ->orWhere('show_in_finished_goods', 1); // Use 1 instead of true for MySQL compatibility
            });
        
        // Debug: Log the query to see what's being fetched
        Log::info("Finished Goods Report Query", [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
            'user_company_id' => auth()->user()->company_id ?? null,
            'user_branch_id' => auth()->user()->branch_id ?? null,
        ]);
        
        // Apply filters
        if ($request->product_assembly_id) {
            $query->where('product_assembly_id', $request->product_assembly_id);
        }
        
        if ($request->production_id) {
            $query->where('id', $request->production_id);
        }
        
        if ($request->from_date && $request->to_date) {
            $query->whereBetween('updated_at', [$request->from_date, $request->to_date]);
        }
        
        $productions = $query->get();
        
        // Debug: Log the productions found
        Log::info("Finished Goods Report - Productions Found", [
            'count' => $productions->count(),
            'production_ids' => $productions->pluck('id')->toArray(),
            'production_statuses' => $productions->pluck('status', 'id')->toArray(),
            'show_in_finished_goods' => $productions->pluck('show_in_finished_goods', 'id')->toArray(),
        ]);
        
        $data = $productions->map(function($production) {
            // Calculate unit price from total production cost
            $totalCost = $this->calculateProductionCost($production->id);
            $unitPrice = $production->no_of_quantity > 0 
                ? $totalCost / $production->no_of_quantity 
                : 0;
            
            // ✅ Calculate totalUsedOrFilled (used in production + filled into containers)
            // Get quantities consumed in subsequent production stages
            $usedInProduction = ItemConsumed::where('material_id', $production->id)
                ->where('is_formula_item', false) // Extra materials consumed
                ->sum('consumed_quantity');
            
            // ✅ FIX: Get filled quantity from packaging materials consumed in filling stage
            // The quantity of packaging materials consumed represents how much finished good was filled
            $fillingWorkflow = Workflow::where('source_type', 'App\Models\Manufacturing\Production')
                ->where('source_id', $production->id)
                ->whereHas('pipelineStage', function($q) {
                    $q->where('is_filling_stage', true);
                })
                ->first();
            
            $filledQuantity = 0;
            if ($fillingWorkflow) {
                // Sum packaging materials consumed in filling stage (represents filled quantity)
                $filledQuantity = \App\Models\ItemConsumed::where('production_id', $production->id)
                    ->where('workflow_id', $fillingWorkflow->id)
                    ->where('is_formula_item', false)
                    ->sum('consumed_quantity');
            }
            
            // Total used or filled = used in production + filled into containers
            $totalUsedOrFilled = $usedInProduction + $filledQuantity;
            
            // Remaining quantity = produced - (used + filled)
            $remainingQty = max(0, $production->no_of_quantity - $totalUsedOrFilled);
            
            // ✅ FIX: For production report, show the finished good (formulation/product assembly), not packaging
            // The "product" field should represent the actual finished good being produced
            $productInfo = null;
            $productStockQuantity = 0;
            
            if ($production->formulation) {
                $productInfo = [
                    'id' => $production->formulation->id,
                    'title' => $production->formulation->formula_name ?? 'Unknown Formulation',
                    'item_code' => $production->formulation->item_code ?? 'N/A',
                ];
                
                // Get product stock for this formulation if it's considered as raw product
                if ($production->formulation->consider_as_raw_product) {
                    $productStock = ProductStock::where('raw_product_id', $production->formulation->id)
                        ->where('stock_type', 'raw_product')
                        ->first();
                    $productStockQuantity = $productStock ? $productStock->quantity : 0;
                }
            } elseif ($production->productAssembly) {
                $productInfo = [
                    'id' => $production->productAssembly->id,
                    'title' => $production->productAssembly->formula_name ?? 'Unknown Product Assembly',
                    'item_code' => $production->productAssembly->item_code ?? 'N/A',
                ];
            } else {
                // Fallback
                $productInfo = [
                    'id' => null,
                    'title' => 'Unknown Product',
                    'item_code' => 'N/A',
                ];
            }
            
            // Get the appropriate color code from productAssembly or formulation
            $colorCode = null;
            if ($production->productAssembly) {
                $colorCode = $production->productAssembly->colorCode;
            } elseif ($production->formulation) {
                $colorCode = $production->formulation->colorCode;
            }
            
            // Get formula name from formulation or product assembly
            $formulaName = $production->formulation?->formula_name 
                ?? $production->productAssembly?->formula_name 
                ?? 'Unknown Formula';
            
            return [
                'product_assembly' => [
                    'id' => $production->productAssembly?->id ?? $production->formulation?->id,
                    'formula_name' => $formulaName,
                    'color_code' => [
                        'id' => $colorCode?->id ?? null,
                        'name' => $colorCode?->name ?? 'N/A',
                        'code' => $colorCode?->code ?? 'N/A',
                        'hex_code' => $colorCode?->hex_code ?? '#000000'
                    ]
                ],
                'product' => $productInfo,
                'product_stock_quantity' => $productStockQuantity,
                'batch_number' => $production->batch_number,
                // ✅ FIX: Return both batch_total_cost and unit_cost for clarity
                'batch_total_cost' => round($totalCost, 2), // Total cost of all raw materials consumed
                'unit_cost' => round($unitPrice, 4), // Cost per unit produced (batch_total_cost / totalProduced)
                'unit_price' => round($unitPrice, 2), // Kept for backward compatibility
                'totalProduced' => $production->no_of_quantity, // Original production quantity
                'totalUsedOrFilled' => $totalUsedOrFilled, // Used in production + filled into containers
                'remainingQty' => $remainingQty, // Remaining stock available
                'breakdown' => [
                    'used_in_production' => $usedInProduction,
                    'filled_quantity' => $filledQuantity
                ],
                'totalSold' => $totalUsedOrFilled, // Deprecated: Use totalUsedOrFilled instead
                'finalStock' => $remainingQty, // Deprecated: Use remainingQty instead
                'created_at' => $production->created_at?->format('Y-m-d H:i:s'),
                'created_date' => $production->created_at?->format('Y-m-d'), // Date only for frontend display
                'updated_at' => $production->updated_at?->format('Y-m-d H:i:s')
            ];
        });
        
        // Apply stock option filter
        if ($request->stock_option === 'in_stock') {
            $data = $data->filter(function($item) {
                return $item['remainingQty'] > 0;
            });
        } elseif ($request->stock_option === 'out_of_stock') {
            $data = $data->filter(function($item) {
                return $item['remainingQty'] <= 0;
            });
        }
        
        return $data->values();
    }

    private function getFillingReport($request)
    {
        Log::info('Filling Report: Starting query', [
            'request_params' => $request->all()
        ]);

        // ✅ Query productions that have filling stage completed
        // One row per batch - no duplicates
        $query = Production::with([
            'formulation.colorCode',
            'productAssembly.colorCode'
        ])
        ->where(function($q) {
            $q->whereNotNull('filling_completed_at')
              ->orWhere('status', 'Completed');
        });
        
        // Apply filters
        if ($request->product_assembly_id) {
            $query->where('formula_id', $request->product_assembly_id);
        }
        
        if ($request->production_id) {
            $query->where('id', $request->production_id);
        }
        
        if ($request->from_date && $request->to_date) {
            $query->whereBetween('updated_at', [$request->from_date, $request->to_date]);
        }
        
        $productions = $query->get();
        
        Log::info('Filling Report: Productions found', [
            'count' => $productions->count(),
            'production_ids' => $productions->pluck('id')->toArray()
        ]);
        
        $data = $productions->map(function($production) {
            // ✅ Calculate formula cost (raw materials consumed)
            $formulaCost = $this->calculateProductionCost($production->id);
            
            // ✅ Get ALL drum types used in filling stage with their costs
            $drumTypes = $this->getDrumTypesWithCosts($production->id);
            
            // ✅ Calculate total drum cost
            $totalDrumCost = collect($drumTypes)->sum('total_cost');
            
            // ✅ Total cost = Formula cost + Drum cost
            $totalBatchCost = $formulaCost + $totalDrumCost;
            
            // ✅ Get batch size and remaining quantity
            $batchSize = $production->batch_size ?? $production->no_of_quantity ?? 0;
            $remainingQty = $production->remaining_quantity ?? 0;

            // ✅ Calculate ORIGINALLY filled drums and kg (before sales)
            $totalDrumsFilled = collect($drumTypes)->sum('num_drums_filled');
            $totalKgFilled = collect($drumTypes)->sum(function($drum) {
                return $drum['num_drums_filled'] * $drum['kg_per_drum'];
            });

            // ✅ Calculate CURRENTLY AVAILABLE drums and kg (after sales)
            $totalDrumsAvailable = collect($drumTypes)->sum('num_drums');
            $totalKgAvailable = collect($drumTypes)->sum('total_kg');

            // ✅ Calculate total sold
            $totalDrumsSold = collect($drumTypes)->sum('num_drums_sold');
            $totalKgSold = $totalKgFilled - $totalKgAvailable;

            // ✅ Remaining unfilled from batch
            $remainingUnfilled = max(0, $batchSize - $totalKgFilled);

            // ✅ Unit cost per kg
            $unitCost = $batchSize > 0 ? $totalBatchCost / $batchSize : 0;

            // Get color code
            $colorCode = $production->productAssembly?->colorCode
                ?? $production->formulation?->colorCode;

            // ✅ Build capacity breakdown string (e.g., "10kg×5 + 5kg×3")
            $capacityBreakdown = $this->buildCapacityBreakdown($drumTypes);

            Log::info('Filling Report: Batch processed', [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'formula_cost' => $formulaCost,
                'drum_cost' => $totalDrumCost,
                'total_cost' => $totalBatchCost,
                'drum_types_count' => count($drumTypes),
                'total_drums_filled' => $totalDrumsFilled,
                'total_drums_available' => $totalDrumsAvailable,
                'total_drums_sold' => $totalDrumsSold
            ]);
            
            return [
                'production_id' => $production->id,
                'product_assembly' => [
                    'id' => $production->productAssembly?->id ?? $production->formulation?->id,
                    'formula_name' => $production->productAssembly?->formula_name
                        ?? $production->formulation?->formula_name
                        ?? 'Unknown Formula',
                    'color_code' => [
                        'id' => $colorCode?->id ?? null,
                        'name' => $colorCode?->name ?? 'N/A',
                        'code' => $colorCode?->code ?? 'N/A',
                        'hex_code' => $colorCode?->hex_code ?? '#000000'
                    ]
                ],
                'batch_number' => $production->batch_number,
                'status' => $production->status,

                // ✅ Batch quantities
                'batch_size' => $batchSize,
                'total_kg_filled' => round($totalKgFilled, 2), // Total kg originally filled into drums
                'total_kg_available' => round($totalKgAvailable, 2), // Current available kg (filled - sold)
                'total_kg_sold' => round($totalKgSold, 2), // Total kg sold
                'remaining_kg_unfilled' => round($remainingUnfilled, 2), // Unfilled portion of batch
                'remaining_kg' => round($remainingUnfilled, 2), // Backward compatibility

                // ✅ Drum information
                'total_drums_filled' => $totalDrumsFilled, // Total drums originally filled
                'total_drums_available' => $totalDrumsAvailable, // Current available drums
                'total_drums_sold' => $totalDrumsSold, // Total drums sold
                'capacity_breakdown' => $capacityBreakdown, // e.g., "10kg×5 + 5kg×3"
                'drum_types' => $drumTypes, // Array of all drum types with details

                // ✅ Cost breakdown
                'formula_cost' => round($formulaCost, 2),
                'drum_cost' => round($totalDrumCost, 2),
                'total_batch_cost' => round($totalBatchCost, 2),
                'unit_cost' => round($unitCost, 4),

                // ✅ Cost calculation explanation
                'cost_calculation' => [
                    'formula' => 'Formula Cost + Drum Cost = Total Cost',
                    'values' => round($formulaCost, 2) . ' + ' . round($totalDrumCost, 2) . ' = ' . round($totalBatchCost, 2),
                    'formula_cost_details' => 'Sum of all raw materials consumed',
                    'drum_cost_details' => collect($drumTypes)->map(function($d) {
                        return $d['num_drums'] . '×' . $d['cost_per_drum'] . ' AED';
                    })->implode(' + ')
                ],

                // ✅ Timestamps
                'filling_completed_at' => $production->filling_completed_at?->format('Y-m-d H:i:s'),
                'created_at' => $production->created_at?->format('Y-m-d H:i:s'),
                'updated_at' => $production->updated_at?->format('Y-m-d H:i:s')
            ];
        });
        
        // Apply stock option filter
        if ($request->stock_option === 'in_stock') {
            $data = $data->filter(function($item) {
                return $item['remaining_kg'] > 0;
            });
        } elseif ($request->stock_option === 'out_of_stock') {
            $data = $data->filter(function($item) {
                return $item['remaining_kg'] <= 0;
            });
        }
        
        return $data->values();
    }
    
    /**
     * ✅ Get all drum types used in filling stage with their costs
     * Returns array of drum types with: kg_per_drum, num_drums, cost_per_drum, total_cost
     * NOW INCLUDES: Deducts sold quantities from sale invoices to show current available stock
     */
    private function getDrumTypesWithCosts($productionId)
    {
        // Get production to fetch batch_number
        $production = Production::find($productionId);
        if (!$production) {
            return [];
        }

        $batchNumber = $production->batch_number;

        // Get all items consumed in filling stage
        $fillingItems = ItemConsumed::where('production_id', $productionId)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->with('material')
            ->get();

        $drumTypes = [];

        foreach ($fillingItems as $item) {
            // Parse notes to get drum info: "Packing: 10 kg × 5 DRUM"
            $notes = $item->notes ?? '';
            $kgPerDrum = $this->extractKgPerDrumFromNotes($notes);
            $numDrums = $this->extractNumDrumsFromNotes($notes);
            $containerType = $this->extractContainerTypeFromNotes($notes);

            if ($kgPerDrum <= 0 || $numDrums <= 0) {
                continue;
            }

            // ✅ FIX: Create unique key using material_id, kg, and container type
            // This ensures different materials (18 LTR vs 3.7 LTR) with same capacity are shown separately
            $drumKey = $item->material_id . '_' . $kgPerDrum . 'kg_' . $containerType;

            // Get drum/container cost
            $drumCostPerUnit = 0;
            $drumMaterialName = $item->material?->title ?? 'Standard ' . ucfirst(strtolower($containerType));

            // Try to find matching drum material in system (use the actual material from ItemConsumed)
            if ($item->material) {
                $drumCostPerUnit = getValuatedUnitPrice($item->material_id, 'opening_price');
            }

            // Aggregate by drum type
            if (!isset($drumTypes[$drumKey])) {
                $drumTypes[$drumKey] = [
                    'drum_type' => $kgPerDrum . 'kg',
                    'container_type' => $containerType,
                    'kg_per_drum' => $kgPerDrum,
                    'num_drums_filled' => 0, // Total filled
                    'num_drums_sold' => 0,   // Total sold
                    'num_drums' => 0,        // Available (filled - sold)
                    'total_kg' => 0,
                    'cost_per_drum' => round($drumCostPerUnit, 2),
                    'total_cost' => 0,
                    'drum_material_name' => $drumMaterialName,
                    'material_id' => $item->material_id,
                    'material_name' => $item->material?->title ?? 'Unknown'
                ];
            }

            $drumTypes[$drumKey]['num_drums_filled'] += $numDrums;
            $drumTypes[$drumKey]['num_drums'] += $numDrums; // Will be adjusted for sold items below
            $drumTypes[$drumKey]['total_kg'] += $kgPerDrum * $numDrums;
            $drumTypes[$drumKey]['total_cost'] += $numDrums * $drumCostPerUnit;
        }

        // ✅ NEW: Subtract sold quantities from sale invoices
        foreach ($drumTypes as $drumKey => &$drum) {
            // Get sold quantity for this specific material, batch, and capacity
            $soldQuantity = SaleInvoiceItem::where('batch_numbers', $batchNumber)
                ->where('raw_product_id', $drum['material_id'])
                ->where('capacity', $drum['kg_per_drum'])
                ->whereHas('saleInvoice', function($q) {
                    $q->whereNotIn('status', ['cancelled', 'draft']);
                })
                ->sum('delivered_quantity');

            $drum['num_drums_sold'] = (int) $soldQuantity;
            $drum['num_drums'] = max(0, $drum['num_drums_filled'] - $soldQuantity); // Available stock
            $drum['total_kg'] = $drum['num_drums'] * $drum['kg_per_drum']; // Update total kg for available stock

            Log::info("Drum Type Stock Calculation", [
                'production_id' => $productionId,
                'batch_number' => $batchNumber,
                'material_id' => $drum['material_id'],
                'material_name' => $drum['material_name'],
                'capacity' => $drum['kg_per_drum'],
                'filled' => $drum['num_drums_filled'],
                'sold' => $drum['num_drums_sold'],
                'available' => $drum['num_drums']
            ]);
        }

        // Round total costs
        foreach ($drumTypes as &$drum) {
            $drum['total_cost'] = round($drum['total_cost'], 2);
        }

        return array_values($drumTypes);
    }
    
    /**
     * ✅ Build capacity breakdown string
     * Example: "18 LTR: 5kg × 4 BAG, 3.7 LTR: 5kg × 2 BAG"
     */
    private function buildCapacityBreakdown($drumTypes)
    {
        if (empty($drumTypes)) {
            return 'No containers filled';
        }

        $parts = [];
        foreach ($drumTypes as $drum) {
            $containerType = $drum['container_type'] ?? 'DRUM';
            $materialName = $drum['material_name'] ?? 'Unknown';
            $parts[] = $materialName . ': ' . $drum['kg_per_drum'] . 'kg × ' . $drum['num_drums'] . ' ' . $containerType;
        }

        return implode(', ', $parts);
    }

/**
 * ✅ NEW: Calculate capacity display based on filling materials
 * Shows actual kg filled per drum (from notes field)
 */
private function calculateCapacityDisplay($fillingMaterials)
{
    if (empty($fillingMaterials)) {
        return 'N/A';
    }
    
    // Get unique capacities from actual kg filled per drum
    $uniqueCapacities = [];
    foreach ($fillingMaterials as $material) {
        // Extract kg per drum from notes field
        $kgPerDrum = $this->extractKgPerDrumFromNotes($material['notes'] ?? '');
        
        if ($kgPerDrum > 0) {
            $key = $kgPerDrum . ' kg';
            $uniqueCapacities[$key] = [
                'value' => $kgPerDrum,
                'unit' => 'kg',
                'container' => strtoupper($material['unit'] ?? 'DRUM')
            ];
        }
    }
    
    if (count($uniqueCapacities) === 0) {
        return 'N/A';
    } elseif (count($uniqueCapacities) === 1) {
        // Single container type: "3 kg/DRUM"
        $capacity = reset($uniqueCapacities);
        return $capacity['value'] . ' ' . $capacity['unit'] . '/' . $capacity['container'];
    } else {
        // Multiple container types: "3 kg, 2 kg/DRUM"
        $containerType = strtoupper($fillingMaterials[0]['unit'] ?? 'DRUM');
        $capacityList = array_map(function($cap) {
            return $cap['value'] . ' ' . $cap['unit'];
        }, $uniqueCapacities);
        return implode(', ', $capacityList) . '/' . $containerType;
    }
}

/**
 * ✅ NEW: Calculate stock display (how many drums of each type with kg per drum)
 * Shows: "4 drums (1×3kg + 3×2kg)"
 */
private function calculateStockDisplay($fillingMaterials, $totalDrums)
{
    if (empty($fillingMaterials)) {
        return '0 drums';
    }
    
    if (count($fillingMaterials) === 1) {
        // Single container type: "1 drum (3kg)"
        $material = $fillingMaterials[0];
        $kgPerDrum = $this->extractKgPerDrumFromNotes($material['notes'] ?? '');
        $numDrums = $this->extractNumDrumsFromNotes($material['notes'] ?? '');
        
        $capacity = $kgPerDrum > 0 ? ' (' . $kgPerDrum . 'kg)' : '';
        return $numDrums . ' drum' . ($numDrums > 1 ? 's' : '') . $capacity;
    } else {
        // Multiple container types: "4 drums (1×3kg + 3×2kg)"
        $breakdown = [];
        foreach ($fillingMaterials as $material) {
            $kgPerDrum = $this->extractKgPerDrumFromNotes($material['notes'] ?? '');
            $numDrums = $this->extractNumDrumsFromNotes($material['notes'] ?? '');
            
            if ($kgPerDrum > 0 && $numDrums > 0) {
                $breakdown[] = $numDrums . '×' . $kgPerDrum . 'kg';
            } else {
                $breakdown[] = $numDrums . ' drums';
            }
        }
        return $totalDrums ;
        // . ' drums (' . implode(' + ', $breakdown) . ')';
    }
}
    
    /**
     * Extract capacity information from product title
     * Examples: "18 LTR TUB" -> ["value" => "18", "unit" => "LTR"]
     *           "3.7 LTR" -> ["value" => "3.7", "unit" => "LTR"]
     */
    private function extractCapacity($title)
    {
        // Pattern to match capacity: number (with optional decimal) followed by unit
        // Supports: LTR, KG, ML, G, L, etc.
        if (preg_match('/(\d+(?:\.\d+)?)\s*(LTR|LITER|LITRE|KG|KILOGRAM|ML|MILLILITER|G|GRAM|L)/i', $title, $matches)) {
            return [
                'value' => $matches[1],
                'unit' => strtoupper($matches[2])
            ];
        }
        
        return [
            'value' => null,
            'unit' => null
        ];
    }
    
    /**
     * Extract kg per drum from notes field
     * Example: "Packing: 3 kg × 1 DRUM" -> 3
     *          "Packing: 2 kg × 3 DRUM" -> 2
     */
    private function extractKgPerDrumFromNotes($notes)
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
     * Extract number of drums/bags/containers from notes field
     * Example: "Packing: 3 kg × 1 DRUM" -> 1
     *          "Packing: 2 kg × 3 DRUM" -> 3
     *          "Packing: 1 kg × 3 BAG" -> 3
     *          "Packing: 5 kg × 5 GALLON" -> 5
     *          "Packing: 10 kg × 2 GLN" -> 2
     */
    private function extractNumDrumsFromNotes($notes)
    {
        if (empty($notes)) {
            return 0;
        }

        // ✅ DYNAMIC FIX: Pattern now supports ANY container type (DRUM, BAG, GALLON, GLN, TUB, etc.)
        // Pattern: "Packing: X kg × Y [ANY_CONTAINER_TYPE]" (supports ×, x, or * as multiplication symbol)
        // This captures the quantity (Y) before any word (container type)
        if (preg_match('/[×x\*]\s*(\d+(?:\.\d+)?)\s*([A-Z]+)/i', $notes, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    /**
     * Extract container type from notes field
     * Example: "Packing: 3 kg × 1 DRUM" -> "DRUM"
     *          "Packing: 2 kg × 3 BAG" -> "BAG"
     *          "Packing: 5 kg × 5 GALLON" -> "GALLON"
     *          "Packing: 10 kg × 2 GLN" -> "GLN"
     */
    private function extractContainerTypeFromNotes($notes)
    {
        if (empty($notes)) {
            return 'DRUM';
        }

        // ✅ DYNAMIC FIX: Pattern extracts ANY container type (DRUM, BAG, GALLON, GLN, TUB, etc.)
        // Pattern: "Packing: X kg × Y [ANY_CONTAINER_TYPE]" (supports ×, x, or * as multiplication symbol)
        // This captures the word (container type) after the quantity
        if (preg_match('/[×x\*]\s*\d+(?:\.\d+)?\s*([A-Z]+)/i', $notes, $matches)) {
            return strtoupper($matches[1]);
        }

        return 'DRUM';
    }
    
    /**
     * Get all filling materials consumed in the filling stage for a production
     */
    private function getAllFillingMaterials($productionId)
    {
        // Get filling materials consumed in the filling stage
        $fillingMaterials = \App\Models\ItemConsumed::where('production_id', $productionId)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->with('material')
            ->get();
            
        $materials = [];
        
        // Get unique filling materials with their consumption details
        $uniqueMaterials = [];
        foreach ($fillingMaterials as $item) {
            if ($item->material) {
                $materialId = $item->material_id;
                if (!isset($uniqueMaterials[$materialId])) {
                    // ✅ Extract capacity from product title (container size)
                    $capacity = $this->extractCapacity($item->material->title ?? '');
                    
                    // ✅ Extract actual kg per drum from notes
                    $kgPerDrum = $this->extractKgPerDrumFromNotes($item->notes ?? '');
                    $numDrums = $this->extractNumDrumsFromNotes($item->notes ?? '');
                    
                    $uniqueMaterials[$materialId] = [
                        'material_id' => $item->material_id,
                        'material_name' => $item->material->title ?? 'Unknown Filling Material',
                        'material_code' => $item->material->item_code ?? 'N/A',
                        'quantity' => $item->consumed_quantity ?? 0,
                        'unit' => $item->unit ?? 'kg',
                        'notes' => $item->notes ?? null,
                        'is_formula_item' => false,
                        // ✅ Capacity fields (container size from title)
                        'capacity_per_unit' => $capacity['value'],
                        'capacity_unit' => $capacity['unit'],
                        // ✅ NEW: Actual filling capacity (kg per drum from notes)
                        'kg_per_drum' => $kgPerDrum,
                        'num_drums' => $numDrums,
                        'product_info' => [
                            'id' => $item->material_id,
                            'title' => $item->material->title ?? 'Unknown Filling Material',
                            'item_code' => $item->material->item_code ?? 'N/A',
                        ],
                        'stock_quantity' => 0
                    ];
                } else {
                    // If material already exists, add to the quantity
                    $uniqueMaterials[$materialId]['quantity'] += $item->consumed_quantity ?? 0;
                }
            }
        }
        
        // Get current stock quantities for each unique material
        foreach ($uniqueMaterials as $materialId => &$material) {
            $productStock = ProductStock::where('raw_product_id', $materialId)
                ->where('stock_type', 'raw_product')
                ->where('company_id', auth()->user()->company_id)
                ->where('branch_id', auth()->user()->branch_id)
                ->first();
            $material['stock_quantity'] = $productStock ? $productStock->quantity : 0;
        }
        
        return array_values($uniqueMaterials);
    }
    
    /**
     * Get product information for filling report
     * Returns the filling materials consumed in the filling stage
     */
    private function getFillingProductInfo($productionId)
    {
        // Get filling materials consumed in the filling stage
        $fillingMaterials = \App\Models\ItemConsumed::where('production_id', $productionId)
            ->whereHas('stage', function($q) {
                $q->where('is_filling_stage', true);
            })
            ->with('material')
            ->get();
            
        // For filling report, we want to show the filling materials, not raw materials
        // Get the first filling material that is actually a filling material
        foreach ($fillingMaterials as $item) {
            if ($item->material && in_array($item->material->product_type, ['filling-material', 'packing-material'])) {
                return [
                    'id' => $item->material_id,
                    'title' => $item->material->title ?? 'Unknown Filling Material',
                    'item_code' => $item->material->item_code ?? 'N/A',
                ];
            }
        }
        
        // If no filling materials found, try to get any consumed material from filling stage
        foreach ($fillingMaterials as $item) {
            if ($item->material) {
                return [
                    'id' => $item->material_id,
                    'title' => $item->material->title ?? 'Unknown Product',
                    'item_code' => $item->material->item_code ?? 'N/A',
                ];
            }
        }
        
        // Fallback - use a dummy product info
        return [
            'id' => null,
            'title' => 'Filling Product',
            'item_code' => 'N/A',
        ];
    }

    private function calculateProductionCost($productionId)
    {
        try {
            // Get production details
            $production = Production::find($productionId);
            if (!$production) {
                return 0;
            }
            
            $totalCost = 0;
            
            // ✅ FIX: Use ACTUAL consumed materials from ItemConsumed table (authoritative source)
            // BUT exclude filling stage materials (packaging materials)
            // Only count materials consumed BEFORE filling stage
            $consumedItems = \App\Models\ItemConsumed::where('production_id', $productionId)
                ->whereHas('stage', function($q) {
                    $q->where('is_filling_stage', false);
                })
                ->get();
            
            Log::info("Production Cost Calculation - Start", [
                'production_id' => $productionId,
                'consumed_items_count' => $consumedItems->count(),
                'consumed_items_ids' => $consumedItems->pluck('id')->toArray()
            ]);
            
            if ($consumedItems->isNotEmpty()) {
                foreach ($consumedItems as $item) {
                    // Get the raw product to fetch valuated unit price
                    $rawProduct = RawProduct::find($item->material_id);
                    
                    if ($rawProduct) {
                        // Use valuated unit price (opening_price) - same as used in production accounting
                        $unitPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                        
                        // Calculate cost: unit_price × consumed_quantity
                        $itemCost = $unitPrice * $item->consumed_quantity;
                        $totalCost += $itemCost;
                        
                        Log::info("Production Cost Calculation - Item", [
                            'production_id' => $productionId,
                            'material_id' => $item->material_id,
                            'material_name' => $rawProduct->title,
                            'consumed_quantity' => $item->consumed_quantity,
                            'unit_price' => $unitPrice,
                            'item_cost' => $itemCost,
                            'running_total' => $totalCost
                        ]);
                    }
                }
            } else {
                // Fallback: Use stock transactions if ItemConsumed is empty
                $consumedTransactions = \App\Models\StockTransaction::where('production_id', $productionId)
                    ->where('stock_type', 'raw_material')
                    ->where('quantity_change', '<', 0)
                    ->get();
                
                foreach ($consumedTransactions as $transaction) {
                    if ($transaction->product_id) {
                        $unitPrice = getValuatedUnitPrice($transaction->product_id, 'opening_price');
                        $consumedQuantity = abs((float) $transaction->quantity_change);
                        $itemCost = $unitPrice * $consumedQuantity;
                        $totalCost += $itemCost;
                    }
                }
            }
            
            Log::info("Production Cost Calculation - Final", [
                'production_id' => $productionId,
                'total_batch_cost' => $totalCost
            ]);
            
            return $totalCost;
        } catch (\Exception $e) {
            Log::error("Production Cost Calculation Error", [
                'production_id' => $productionId,
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    private function getTotalSold($productionId)
    {
        // Implement logic to get total sold quantity for a production
        // This might involve checking sales records
        return 0; // Placeholder
    }

    private function getFinalStock($productionId)
    {
        // Implement logic to get final stock for a production
        // This might involve checking stock transactions
        return 0; // Placeholder
    }

    private function getTotalFilledItemsSold($productionId)
    {
        // Get total quantity sold for this production's finished goods
        // This would typically involve checking sale orders, invoices, or stock movements
        // For now, we'll check stock transactions that show outward movements
        
        $totalSold = \App\Models\StockTransaction::where('production_id', $productionId)
            ->where('stock_type', 'finished_good')
            ->where('quantity_change', '<', 0) // Outward movements (sales)
            ->sum('quantity_change');
            
        return abs((float) $totalSold); // Convert to positive number
    }

    private function getFinalFilledItemsStock($fillingDetailId)
    {
        // Implement logic to get final stock for filled items
        return 0; // Placeholder
    }

    public function rawProductStock(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $rawProductParams = [];

            if (!empty($request->product_type)) {
                $rawProductParams['product_type'] = $request->product_type;
            }

            if (!empty($request->valuation_method)) {
                $rawProductParams['valuation_method'] = $request->valuation_method;
            }

            if (!empty($request->raw_product_id)) {
                $rawProductParams['id'] = $request->raw_product_id;
            }

            $rawProductsQuery = RawProduct::query()->with('unit', 'subUnit', 'thumbnail');

            if (count($rawProductParams) > 0) {
                $rawProductsQuery->where($rawProductParams);
            }

            $rawProducts = $rawProductsQuery->get();

            if (!empty($request->raw_product_id)) {
                $goodReceiveNoteItems = GoodReceiveNoteItem::query()->where('raw_product_id', $request->raw_product_id)->get();
                $fillings = FillingCalculation::query()->where('raw_product_id', $request->raw_product_id)->get();
                $deliveryNotes = DeliveryNote::query()->where('delivery_note_for', 'material')->whereHas('deliveryNoteItems', function ($query) use ($request) {
                    $query->where('raw_product_id', $request->raw_product_id);
                })->get();
                $productions = Production::query()->whereHas('productionItems', function ($query) use ($request) {
                    $query->where('raw_product_id', $request->raw_product_id);
                })->get();
                $saleInvoiceItems = SaleInvoiceItem::query()->where('raw_product_id', $request->raw_product_id)->get();
                $debitNoteItems = DebitNoteItem::query()->where('raw_product_id', $request->raw_product_id)->get();
            } else {
                $goodReceiveNoteItems = GoodReceiveNoteItem::all();
                $productions = Production::all();
                $fillings = FillingCalculation::all();
                $deliveryNotes = DeliveryNote::query()->where('delivery_note_for', 'material')->get();
                $saleInvoiceItems = SaleInvoiceItem::all();
                $debitNoteItems = DebitNoteItem::all();
            }

            $stock = [];
            foreach ($rawProducts as $rawProduct) {
                $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                $stockItem = [
                    'id' => $rawProduct->id,
                    'title' => $rawProduct->title,
                    'item_code' => $rawProduct->item_code,
                    'unit' => $rawProduct->unit->short_name,
                    'sub_unit' => $rawProduct->subUnit->short_name,
                    'product_type' => $rawProduct->product_type,
                    'valuation_method' => $rawProduct->valuation_method,
                    'stock' => [
                        'opening_stock' => $rawProduct->opening_stock,
                        'purchase_stock' => 0,
                        'sale_stock' => 0,
                        'used_stock' => 0,
                        'debit_note_stock' => 0,
                        'available_stock' => $rawProduct->opening_stock - $rawProduct->used_stock - $rawProduct->sale_stock,
                    ],
                    'costing' => [
                        'opening_stock_cost' => $rawProduct->opening_stock_unit_balance,
                        'valuated_opening_stock_price' => $valuationPrice,
                        'total_valuated_opening_stock_price' => 0,
                        'selling_price' => $rawProduct->retail_price,
                        'valuated_selling_price' => $rawProduct->sale_valuated_unit_price,
                        'total_valuated_selling_price' => 0,
                    ]
                ];

                // Calculate purchase stock from GRN items
                foreach ($goodReceiveNoteItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['purchase_stock'] += $item->received_quantity;
                    }
                }

                // Calculate used stock from production
                foreach ($productions as $production) {
                    foreach ($production->productionItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $quantityUsed = $item->quantity * $production->no_of_quantity;
                            $stockItem['stock']['used_stock'] += $quantityUsed;
                        }
                    }
                }

                // Calculate used stock from filling
                foreach ($fillings as $filling) {
                    if ($filling->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['used_stock'] += $filling->required_quantity;
                    }
                }

                // Calculate sale stock from delivery notes
                foreach ($deliveryNotes as $deliveryNote) {
                    foreach ($deliveryNote->deliveryNoteItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $stockItem['stock']['sale_stock'] += $item->delivered_quantity;
                        }
                    }
                }

                // Calculate sale stock from sale invoices
                foreach ($saleInvoiceItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['sale_stock'] += $item->delivered_quantity;
                    }
                }

                // Calculate debit note stock (materials returned to vendor - decreases inventory)
                foreach ($debitNoteItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['debit_note_stock'] += $item->returned_quantity;
                    }
                }

                // Calculate available stock using the correct formula:
                // Current stock = Opening stock + Purchased stock - Used stock - Sold stock - Debit note stock
                $stockItem['stock']['available_stock'] = 
                    $stockItem['stock']['opening_stock'] + 
                    $stockItem['stock']['purchase_stock'] - 
                    $stockItem['stock']['used_stock'] - 
                    $stockItem['stock']['sale_stock'] - 
                    $stockItem['stock']['debit_note_stock'];

                // Calculate total valuated opening stock price and total valuated selling price correctly
                $stockItem['costing']['total_valuated_opening_stock_price'] = $stockItem['costing']['valuated_opening_stock_price'] * $stockItem['stock']['available_stock'];
                $stockItem['costing']['total_valuated_selling_price'] = $stockItem['costing']['valuated_selling_price'] * $stockItem['stock']['available_stock'];

                $stock[] = $stockItem;
            }

            if ($request->stock_option == 'in_stock') {
                $stock = array_filter($stock, function ($item) {
                    return $item['stock']['available_stock'] > 0;
                });
            } elseif ($request->stock_option == 'out_of_stock') {
                $stock = array_filter($stock, function ($item) {
                    return $item['stock']['available_stock'] <= 0;
                });
            }

            return array_values($stock);
        }, 'Raw Product Stock Report fetched successfully.', 'Failed to fetch Raw Product Stock Report.');
    }

    /**
     * Print raw product stock report
     * Returns data optimized for print layout with specific frontend requirements
     */
    public function rawProductStockPrint(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Build query with all relationships needed for print
            $query = RawProduct::query()
                ->with(['unit', 'subUnit', 'rawProductCategory', 'thumbnail']);

            // Apply filters
            if (!empty($request->product_type)) {
                $query->where('product_type', $request->product_type);
            }

            if (!empty($request->valuation_method)) {
                $query->where('valuation_method', $request->valuation_method);
            }

            if (!empty($request->raw_product_id)) {
                $query->where('id', $request->raw_product_id);
            }

            if (!empty($request->category_id)) {
                $query->where('raw_product_category_id', $request->category_id);
            }

            if (!empty($request->search)) {
                $searchTerm = $request->search;
                $query->where(function($q) use ($searchTerm) {
                    $q->where('title', 'like', "%{$searchTerm}%")
                      ->orWhere('item_code', 'like', "%{$searchTerm}%");
                });
            }

            $rawProducts = $query->get();

            // Get all related data for stock calculations
            $goodReceiveNoteItems = GoodReceiveNoteItem::all();
            $productions = Production::with('productionItems')->get();
            $fillings = FillingCalculation::all();
            $deliveryNotes = DeliveryNote::query()->where('delivery_note_for', 'material')->with('deliveryNoteItems')->get();
            $saleInvoiceItems = SaleInvoiceItem::all();
            $debitNoteItems = DebitNoteItem::all();

            // Build print data
            $printData = $rawProducts->map(function ($rawProduct) use (
                $goodReceiveNoteItems, $productions, $fillings, $deliveryNotes, $saleInvoiceItems, $debitNoteItems
            ) {
                $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                
                // Calculate stock values
                $openingStock = $rawProduct->opening_stock ?? 0;
                $purchaseStock = 0;
                $usedStock = 0;
                $saleStock = 0;
                $debitNoteStock = 0;

                // Calculate purchase stock from GRN items
                foreach ($goodReceiveNoteItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $purchaseStock += $item->received_quantity;
                    }
                }

                // Calculate used stock from production
                foreach ($productions as $production) {
                    foreach ($production->productionItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $usedStock += $item->quantity * $production->no_of_quantity;
                        }
                    }
                }

                // Calculate used stock from filling
                foreach ($fillings as $filling) {
                    if ($filling->raw_product_id == $rawProduct->id) {
                        $usedStock += $filling->required_quantity;
                    }
                }

                // Calculate sale stock from delivery notes
                foreach ($deliveryNotes as $deliveryNote) {
                    foreach ($deliveryNote->deliveryNoteItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $saleStock += $item->delivered_quantity;
                        }
                    }
                }

                // Calculate sale stock from sale invoices
                foreach ($saleInvoiceItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $saleStock += $item->delivered_quantity;
                    }
                }

                // Calculate debit note stock
                foreach ($debitNoteItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $debitNoteStock += $item->returned_quantity;
                    }
                }

                // Calculate available stock
                $availableStock = $openingStock + $purchaseStock - $usedStock - $saleStock - $debitNoteStock;
                
                // Calculate stock value
                $stockValue = $valuationPrice * $availableStock;

                // Determine stock status
                $minStockLevel = $rawProduct->min_stock_level ?? 0;
                $stockStatus = 'in_stock';
                if ($availableStock <= 0) {
                    $stockStatus = 'out_of_stock';
                } elseif ($minStockLevel > 0 && $availableStock <= $minStockLevel) {
                    $stockStatus = 'low_stock';
                }

                return [
                    'id' => $rawProduct->id,
                    'item_code' => $rawProduct->item_code,
                    'title' => $rawProduct->title,
                    'product_type' => $rawProduct->product_type,
                    'valuation_method' => $rawProduct->valuation_method,
                    'raw_product_category' => [
                        'id' => $rawProduct->rawProductCategory?->id,
                        'name' => $rawProduct->rawProductCategory?->name ?? 'Uncategorized',
                        'code' => $rawProduct->rawProductCategory?->code ?? 'N/A'
                    ],
                    'unit' => [
                        'id' => $rawProduct->unit?->id,
                        'name' => $rawProduct->unit?->name,
                        'short_name' => $rawProduct->unit?->short_name
                    ],
                    'sub_unit' => [
                        'id' => $rawProduct->subUnit?->id,
                        'name' => $rawProduct->subUnit?->name,
                        'short_name' => $rawProduct->subUnit?->short_name
                    ],
                    'raw_stock_quantity' => round($availableStock, 2),
                    'stock' => [
                        'opening_stock' => round($openingStock, 2),
                        'purchase_stock' => round($purchaseStock, 2),
                        'used_stock' => round($usedStock, 2),
                        'sale_stock' => round($saleStock, 2),
                        'debit_note_stock' => round($debitNoteStock, 2),
                        'available_stock' => round($availableStock, 2)
                    ],
                    'min_stock_level' => round($minStockLevel, 2),
                    'opening_stock_unit_balance' => round($rawProduct->opening_stock_unit_balance ?? 0, 2),
                    'unit_price' => round($valuationPrice, 2),
                    'stock_value' => round($stockValue, 2),
                    'stock_status' => $stockStatus
                ];
            });

            // Apply stock option filter
            if ($request->stock_option === 'in_stock') {
                $printData = $printData->filter(function($item) {
                    return $item['stock']['available_stock'] > 0 && $item['stock_status'] !== 'low_stock';
                });
            } elseif ($request->stock_option === 'low_stock') {
                $printData = $printData->filter(function($item) {
                    return $item['stock_status'] === 'low_stock';
                });
            } elseif ($request->stock_option === 'out_of_stock') {
                $printData = $printData->filter(function($item) {
                    return $item['stock']['available_stock'] <= 0;
                });
            }

            return $printData->values()->toArray();
        }, 'Raw Product Stock Print Report fetched successfully.', 'Failed to fetch Raw Product Stock Print Report.');
    }

    public function stockAlerts(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $stockType = $request->input('stock_type', 'all');
            $fillingProductId = $request->input('filling_product_id');
            
            $alerts = [];
            
            // Get raw product alerts
            if ($stockType === 'all' || $stockType === 'raw-products') {
                $rawProductAlerts = $this->getRawProductAlerts();
                $alerts = array_merge($alerts, $rawProductAlerts);
            }
            
            // Get finish goods alerts
            if ($stockType === 'all' || $stockType === 'finish-goods') {
                $finishGoodAlerts = $this->getFinishGoodAlerts($fillingProductId);
                $alerts = array_merge($alerts, $finishGoodAlerts);
            }
            
            // Sort by severity (biggest shortage first)
            usort($alerts, function ($a, $b) {
                $shortageA = $a['min_stock_level'] - $a['current_stock'];
                $shortageB = $b['min_stock_level'] - $b['current_stock'];
                return $shortageB <=> $shortageA;
            });
            
            return $alerts;
        }, 'Stock alerts fetched successfully.', 'Failed to fetch stock alerts.');
    }
    
    private function getRawProductAlerts()
    {
        $companyId = auth()->user()->company_id ?? 1;
        $branchId = auth()->user()->branch_id ?? 1;
        
        $rawProducts = DB::table('raw_products as rp')
            ->leftJoin('product_stocks as ps', function($join) {
                $join->on('rp.id', '=', 'ps.raw_product_id')
                     ->where('ps.stock_type', '=', 'raw_product')
                     ->where('ps.company_id', '=', DB::raw('rp.company_id'))
                     ->where(function($query) {
                         $query->where('ps.branch_id', '=', DB::raw('rp.branch_id'))
                               ->orWhere('ps.branch_id', '=', 0);
                     });
            })
            ->leftJoin('units as u', 'rp.unit_id', '=', 'u.id')
            ->leftJoin('units as su', 'rp.sub_unit_id', '=', 'su.id')
            ->select([
                'rp.id',
                'rp.title',
                'rp.item_code',
                'rp.min_stock_level',
                'u.name as unit_name',
                'su.name as sub_unit_name',
                DB::raw('COALESCE(ps.quantity, 0) as current_stock')
            ])
            ->whereRaw('COALESCE(ps.quantity, 0) < rp.min_stock_level')
            ->where('rp.min_stock_level', '>', 0)
            ->where('rp.company_id', $companyId)
            ->where(function($query) use ($branchId) {
                $query->where('rp.branch_id', $branchId)
                      ->orWhere('rp.branch_id', 0);
            })
            ->whereNull('rp.deleted_at')
            ->orderByRaw('(rp.min_stock_level - COALESCE(ps.quantity, 0)) DESC')
            ->orderBy('rp.created_at', 'desc')
            ->get();
        
        return $rawProducts->map(function ($rawProduct) {
            return [
                'id' => $rawProduct->id,
                'title' => $rawProduct->title,
                'item_code' => $rawProduct->item_code,
                'product' => $rawProduct->title . ' (' . $rawProduct->item_code . ')',
                'unit' => $rawProduct->unit_name ?? '',
                'sub_unit' => $rawProduct->sub_unit_name ?? '',
                'min_stock_level' => (float) $rawProduct->min_stock_level,
                'current_stock' => (float) $rawProduct->current_stock,
                'stock_type' => 'raw-product',
                'shortage' => (float) $rawProduct->min_stock_level - (float) $rawProduct->current_stock
            ];
        })->toArray();
    }
    
    private function getFinishGoodAlerts($fillingProductId = null)
    {
        $companyId = auth()->user()->company_id ?? 1;
        $branchId = auth()->user()->branch_id ?? 1;
        
        $lowStockThreshold = 5;
        
        $query = DB::table('product_stocks as ps')
            ->leftJoin('product_assemblies as pa', 'ps.product_assembly_id', '=', 'pa.id')
            ->leftJoin('units as u', 'ps.unit_id', '=', 'u.id')
            ->leftJoin('units as su', 'ps.sub_unit_id', '=', 'su.id')
            ->leftJoin('raw_products as rp', 'ps.raw_product_id', '=', 'rp.id')
            ->select([
                'ps.id',
                'ps.product_assembly_id',
                'ps.raw_product_id',
                'ps.capacity',
                'ps.quantity as current_stock',
                'pa.formula_name',
                'u.name as unit_name',
                'su.name as sub_unit_name',
                'rp.title as raw_product_title',
                'rp.item_code as raw_product_code'
            ])
            ->where('ps.stock_type', 'finish_goods')
            ->where('ps.quantity', '<=', $lowStockThreshold)
            ->where('ps.quantity', '>=', 0)
            ->where('ps.company_id', $companyId)
            ->where(function($query) use ($branchId) {
                $query->where('ps.branch_id', $branchId)
                      ->orWhere('ps.branch_id', 0);
            })
            ->whereNull('ps.deleted_at');
        
        if ($fillingProductId) {
            $query->where('ps.raw_product_id', $fillingProductId);
        }
        
        $finishGoods = $query->orderBy('ps.quantity', 'asc')
            ->orderBy('ps.created_at', 'desc')
            ->get();
        
        return $finishGoods->map(function ($stock) use ($lowStockThreshold) {
            $productDisplay = '';
            $fillingProductDisplay = '';
            
            if ($stock->formula_name) {
                $productDisplay = $stock->formula_name;
            }
            
            if ($stock->raw_product_title && $stock->raw_product_code) {
                $fillingProductDisplay = $stock->raw_product_title . ' (' . $stock->raw_product_code . ')';
            }
            
            return [
                'id' => $stock->product_assembly_id ?? $stock->id,
                'title' => $stock->formula_name ?? 'Unknown Product',
                'formula_name' => $stock->formula_name ?? '',
                'product' => $productDisplay,
                'capacity' => (float) ($stock->capacity ?? 0),
                'unit' => $stock->unit_name ?? '',
                'sub_unit' => $stock->sub_unit_name ?? '',
                'raw_product_title' => $stock->raw_product_title ?? '',
                'raw_product_code' => $stock->raw_product_code ?? '',
                'filling_product' => $fillingProductDisplay,
                'min_stock_level' => (float) $lowStockThreshold, // Using threshold as min level
                'current_stock' => (float) $stock->current_stock,
                'stock_type' => 'finish-good',
                'shortage' => (float) $lowStockThreshold - (float) $stock->current_stock
            ];
        })->toArray();
    }

    /**
     * STEP 18: Finished Goods Report - Formula Grouping
     * 
     * Shows finished goods report grouped by formula, not by batch.
     * Only shows productions past "Produced Goods" stage.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function finishedGoodsFormulaReport(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Step 18.1: Filter Productions
            $query = Production::with([
                'formulation.colorCode',
                'formulation.category',
                'productAssembly.colorCode',
            ])
            ->where('show_in_finished_goods', true)
            ->whereNotNull('filling_completed_at')
            ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial']);

            // Apply filters
            if ($request->formula_id) {
                $query->where('formula_id', $request->formula_id);
            }

            if ($request->from_date && $request->to_date) {
                $query->whereBetween('filling_completed_at', [$request->from_date, $request->to_date]);
            }

            $productions = $query->orderBy('formula_id')->orderBy('created_at', 'asc')->get();

            // Step 18.2: Group by Formula
            $formulaGroups = $productions->groupBy('formula_id');

            $reportData = [];

            foreach ($formulaGroups as $formulaId => $formulaProductions) {
                if (!$formulaId) continue;

                $firstProduction = $formulaProductions->first();
                $formula = $firstProduction->formulation ?? $firstProduction->productAssembly;
                
                if (!$formula) continue;

                // Get color code
                $colorCode = $formula->colorCode;

                // Step 18.3: Get Source Batches and calculate totals
                $sourceBatches = [];
                $capacityBreakdown = [];
                $totalDrums = 0;
                $totalStockValue = 0;

                foreach ($formulaProductions as $production) {
                    // Get filled drums from filling calculations
                    $fillingCalcs = FillingCalculation::where('production_id', $production->id)->get();
                    
                    $batchDrums = 0;
                    $batchQuantityUsed = 0;

                    foreach ($fillingCalcs as $calc) {
                        $drums = $calc->required_quantity ?? 0;
                        $capacity = $calc->capacity ?? 0;
                        $unitPrice = $calc->unit_price ?? 0;

                        $batchDrums += $drums;
                        $batchQuantityUsed += ($drums * $capacity);

                        // Aggregate by capacity
                        $capacityKey = $capacity . 'kg/drum';
                        if (!isset($capacityBreakdown[$capacityKey])) {
                            $capacityBreakdown[$capacityKey] = [
                                'capacity' => $capacityKey,
                                'capacity_value' => $capacity,
                                'quantity' => 0,
                                'unit' => 'drum',
                                'unit_price' => $unitPrice,
                                'total_value' => 0,
                            ];
                        }
                        $capacityBreakdown[$capacityKey]['quantity'] += $drums;
                        $capacityBreakdown[$capacityKey]['total_value'] += ($drums * $unitPrice);
                    }

                    // Get sold quantity
                    $soldQuantity = \App\Models\Sale\SaleItemBatchAllocation::where('production_id', $production->id)
                        ->sum('allocated_quantity');

                    $availableDrums = max(0, $batchDrums - $soldQuantity);
                    $totalDrums += $availableDrums;

                    if ($batchDrums > 0) {
                        $sourceBatches[] = [
                            'batch_id' => $production->batch_number,
                            'production_id' => $production->id,
                            'quantity_used' => $batchQuantityUsed . 'kg',
                            'drums_filled' => $batchDrums,
                            'drums_sold' => $soldQuantity,
                            'drums_available' => $availableDrums,
                            'created_at' => $production->created_at->format('Y-m-d'),
                        ];
                    }
                }

                // Calculate total stock value
                foreach ($capacityBreakdown as $cap) {
                    $totalStockValue += $cap['total_value'];
                }

                $reportData[] = [
                    'formula_id' => $formulaId,
                    'formula_name' => $formula->formula_name ?? 'Unknown Formula',
                    'formula_code' => $formula->formula_code ?? $formula->item_code ?? 'N/A',
                    'color' => $colorCode?->name ?? 'N/A',
                    'color_code' => $colorCode?->code ?? 'N/A',
                    'category' => $formula->category?->name ?? 'N/A',
                    'total_drums' => $totalDrums,
                    'capacity_breakdown' => array_values($capacityBreakdown),
                    'source_batches' => $sourceBatches,
                    'total_stock_value' => round($totalStockValue, 2),
                    'batches_count' => count($sourceBatches),
                ];
            }

            // Apply stock filter
            if ($request->stock_option === 'in_stock') {
                $reportData = array_filter($reportData, fn($item) => $item['total_drums'] > 0);
            } elseif ($request->stock_option === 'out_of_stock') {
                $reportData = array_filter($reportData, fn($item) => $item['total_drums'] <= 0);
            }

            return array_values($reportData);
        }, 'Finished goods formula report retrieved successfully', 'Failed to retrieve finished goods formula report');
    }

    /**
     * STEP 19: Filling Report - Single Batch with Breakdown
     * 
     * Shows 1 row per batch (not repeated), with capacity breakdown showing different drums filled.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function fillingBatchReport(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Get all productions with filling stage completed
            $query = Production::with([
                'formulation.colorCode',
                'productAssembly.colorCode',
            ])
            ->whereNotNull('filling_completed_at')
            ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial']);

            // Apply filters
            if ($request->formula_id) {
                $query->where('formula_id', $request->formula_id);
            }

            if ($request->production_id) {
                $query->where('id', $request->production_id);
            }

            if ($request->from_date && $request->to_date) {
                $query->whereBetween('filling_completed_at', [$request->from_date, $request->to_date]);
            }

            $productions = $query->orderBy('created_at', 'desc')->get();

            $reportData = [];

            foreach ($productions as $production) {
                $formula = $production->formulation ?? $production->productAssembly;
                $colorCode = $formula?->colorCode;

                // Get ALL drum types filled (different capacities)
                $fillingCalcs = FillingCalculation::with('product')
                    ->where('production_id', $production->id)
                    ->get();

                // Aggregate by capacity
                $capacityBreakdown = [];
                $totalDrums = 0;
                $totalStockValue = 0;

                foreach ($fillingCalcs as $calc) {
                    $capacity = $calc->capacity ?? 0;
                    $drums = $calc->required_quantity ?? 0;
                    $unitPrice = $calc->unit_price ?? 0;
                    $retailPrice = $calc->retail_price ?? 0;

                    // Get container info from raw product
                    $containerName = $calc->product?->title ?? 'Unknown Container';
                    
                    // Extract container size from title (e.g., "3.7L" from "3.7L Drum")
                    $containerSize = '';
                    if (preg_match('/(\d+(?:\.\d+)?)\s*(L|LTR|LITER|ML)/i', $containerName, $matches)) {
                        $containerSize = $matches[1] . $matches[2];
                    }

                    $capacityLabel = $capacity . 'kg/drum';
                    if ($containerSize) {
                        $capacityLabel .= ' (' . $containerSize . ')';
                    }

                    $capacityKey = $capacity . '_' . ($calc->raw_product_id ?? 0);
                    
                    if (!isset($capacityBreakdown[$capacityKey])) {
                        $capacityBreakdown[$capacityKey] = [
                            'capacity' => $capacityLabel,
                            'capacity_value' => $capacity,
                            'container_name' => $containerName,
                            'container_size' => $containerSize,
                            'quantity' => 0,
                            'unit' => 'drum',
                            'unit_price' => $unitPrice,
                            'retail_price' => $retailPrice,
                            'total_value' => 0,
                        ];
                    }

                    $capacityBreakdown[$capacityKey]['quantity'] += $drums;
                    $capacityBreakdown[$capacityKey]['total_value'] += ($drums * $unitPrice);
                    $totalDrums += $drums;
                    $totalStockValue += ($drums * $unitPrice);
                }

                // Get current stock from product_stocks
                $currentStock = ProductStock::where('production_id', $production->id)
                    ->where('stock_type', 'finish_goods')
                    ->sum('quantity');

                $reportData[] = [
                    'production_id' => $production->id,
                    'batch_id' => $production->batch_number,
                    'formula_id' => $production->formula_id,
                    'formula_name' => $formula?->formula_name ?? 'Unknown Formula',
                    'formula_code' => $formula?->formula_code ?? $formula?->item_code ?? 'N/A',
                    'color' => $colorCode?->name ?? 'N/A',
                    'color_code' => $colorCode?->code ?? 'N/A',
                    'batch_size' => $production->batch_size ?? $production->no_of_quantity,
                    'adjusted_batch_size' => $production->adjusted_batch_size ?? $production->batch_size,
                    'capacity_breakdown' => array_values($capacityBreakdown),
                    'total_drums' => $totalDrums,
                    'current_stock' => $currentStock,
                    'total_stock_value' => round($totalStockValue, 2),
                    'filling_completed_at' => $production->filling_completed_at?->format('Y-m-d H:i:s'),
                    'created_at' => $production->created_at?->format('Y-m-d H:i:s'),
                ];
            }

            // Apply stock filter
            if ($request->stock_option === 'in_stock') {
                $reportData = array_filter($reportData, fn($item) => $item['current_stock'] > 0);
            } elseif ($request->stock_option === 'out_of_stock') {
                $reportData = array_filter($reportData, fn($item) => $item['current_stock'] <= 0);
            }

            return array_values($reportData);
        }, 'Filling batch report retrieved successfully', 'Failed to retrieve filling batch report');
    }
}
