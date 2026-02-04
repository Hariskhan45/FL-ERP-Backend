<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Attachment;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Warehouse\ProductStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductAssemblyController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return ProductAssembly::with(['category', 'productAssemblyItems', 'colorCode'])
                ->active()
                ->where('status', '!=', 'archived')
                ->orderBy('created_at', 'DESC')
                ->get();
        }, 'Product Assembly List', 'Product Assembly List Error');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Check for duplicate formula (same name + base_color + category)
            $formulaName = $request->formula_name ?? $request->name;
            $existingFormula = ProductAssembly::where('formula_name', $formulaName)
                ->where('base_color', $request->base_color)
                ->where('category_id', $request->category_id)
                ->where('status', '!=', 'archived')
                ->first();

            if ($existingFormula) {
                throw new \Exception('A formula with the same name, base color, and category already exists.');
            }

            // Generate code
            $codeData = generateCode('product_assembly');

            // Create product assembly
            $productAssembly = new ProductAssembly();
            $productAssembly->formula_name = $formulaName;
            $productAssembly->formula_code = $codeData['product_assembly'];
            $productAssembly->category_id = $request->category_id;
            $productAssembly->merging_formula_id = $request->merging_formula_id;
            $productAssembly->merging_formula_quantity = $request->merging_formula_quantity;
            
            // Handle color_code_id mapping from base_color if color_code_id is not provided
            if ($request->color_code_id) {
                $productAssembly->color_code_id = $request->color_code_id;
            } elseif ($request->base_color) {
                // Try to find color code by code field first, then by name (case-insensitive)
                $colorCodeQuery = \App\Models\Manufacturing\ColorCode::query()->active();
                
                // If base_color_category_id is provided, filter by category
                if ($request->base_color_category_id) {
                    $colorCodeQuery->where('code_category_id', $request->base_color_category_id);
                }
                
                // Search by code field first (exact match), then by name (partial match)
                $colorCode = $colorCodeQuery->where(function($query) use ($request) {
                    $query->where('code', $request->base_color)
                          ->orWhere('name', 'LIKE', '%' . $request->base_color . '%')
                          ->orWhere('name', 'LIKE', $request->base_color);
                })->first();
                
                $productAssembly->color_code_id = $colorCode ? $colorCode->id : null;
            } else {
                $productAssembly->color_code_id = null;
            }
            
            $productAssembly->type = $request->type ?? null;
            $productAssembly->base_color = $request->base_color ?? null;
            $productAssembly->version = $request->version ?? null;
            $productAssembly->lab_reference = $request->lab_reference ?? null;
            $productAssembly->approved_by_id = $request->approved_by_id ?? null;
            $productAssembly->approved_at = $request->approved_at ?? null;
            $productAssembly->current_state = $request->current_state ?? 'draft';
            $productAssembly->status = $request->status ?? 'active';
            $productAssembly->save();

            $rawProducts = $request->raw_products;
            foreach ($rawProducts as $rawProduct) {
                $productAssembly->productAssemblyItems()->create([
                    'lab_reference' => $request->lab_reference ?? null,
                    'raw_product_id' => $rawProduct['raw_product_id'],
                    'quantity' => $rawProduct['quantity'],
                    'unit_id' => $rawProduct['unit_id'],
                    'cost' => $rawProduct['unit_price'] ?? $rawProduct['cost'] ?? 0,
                    'total' => $rawProduct['total'] ?? 0,
                    'subunit_id' => $rawProduct['subunit_id'] ?? null,
                    'percentage' => $rawProduct['percentage'] ?? null,
                ]);
            }

            // Handle attachments if provided
            if ($request->has('attachments') && is_array($request->attachments)) {
                foreach ($request->attachments as $attachment) {
                    if (isset($attachment['file']) || isset($attachment['document'])) {
                        $file = $attachment['file'] ?? $attachment['document'];
                        $fileId = uploadMedia($file, 'product_assembly');
                        
                        if ($fileId) {
                            $productAssembly->attachments()->create([
                                'name' => $attachment['name'],
                                'file_id' => $fileId,
                                'source_id' => $productAssembly->id,
                                'source_type' => ProductAssembly::class,
                                'attachment_for' => 'product_assembly',
                                'description' => $attachment['description'] ?? null,
                            ]);
                        }
                    }
                }
            }

            // Record activity (handled by BaseModel, but we can add custom activity if needed)
            $this->recordActivity($productAssembly, 'Product Assembly created with code: ' . $productAssembly->formula_code, EventTypeEnum::CREATED->value);

            return $productAssembly->load(['category', 'productAssemblyItems', 'colorCode', 'attachments']);
        }, 'Product Assembly Created', 'Product Assembly Creation Failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            return ProductAssembly::with(['category', 'productAssemblyItems.product', 'productAssemblyItems.unit', 'colorCode', 'attachments'])
                ->active()
                ->find($productAssembly->id);
        }, 'Product Assembly', 'Product Assembly Error');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            return ProductAssembly::query()
                ->with(['category', 'productAssemblyItems.product', 'productAssemblyItems.unit', 'colorCode', 'attachments'])
                ->active()
                ->find($productAssembly->id);
        }, 'Product Assembly', 'Product Assembly Error');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($request, $productAssembly) {
            // Check for duplicate formula (excluding current record)
            $formulaName = $request->formula_name ?? $request->name;
            $existingFormula = ProductAssembly::where('formula_name', $formulaName)
                ->where('base_color', $request->base_color)
                ->where('category_id', $request->category_id)
                ->where('id', '!=', $productAssembly->id)
                ->where('status', '!=', 'archived')
                ->first();

            if ($existingFormula) {
                throw new \Exception('A formula with the same name, base color, and category already exists.');
            }

            // Update base details
            $productAssembly->formula_name = $formulaName;
            $productAssembly->category_id = $request->category_id;
            
            // Handle color_code_id mapping from base_color if color_code_id is not provided
            if ($request->color_code_id) {
                $productAssembly->color_code_id = $request->color_code_id;
            } elseif ($request->base_color) {
                // Try to find color code by code field first, then by name (case-insensitive)
                $colorCodeQuery = \App\Models\Manufacturing\ColorCode::query()->active();
                
                // If base_color_category_id is provided, filter by category
                if ($request->base_color_category_id) {
                    $colorCodeQuery->where('code_category_id', $request->base_color_category_id);
                }
                
                // Search by code field first (exact match), then by name (partial match)
                $colorCode = $colorCodeQuery->where(function($query) use ($request) {
                    $query->where('code', $request->base_color)
                          ->orWhere('name', 'LIKE', '%' . $request->base_color . '%')
                          ->orWhere('name', 'LIKE', $request->base_color);
                })->first();
                
                $productAssembly->color_code_id = $colorCode ? $colorCode->id : null;
            }
            // If neither is provided, keep existing value
            
            $productAssembly->merging_formula_id = $request->merging_formula_id;
            $productAssembly->merging_formula_quantity = $request->merging_formula_quantity;
            $productAssembly->type = $request->type ?? $productAssembly->type;
            $productAssembly->base_color = $request->base_color ?? $productAssembly->base_color;
            $productAssembly->version = $request->version ?? $productAssembly->version;
            $productAssembly->lab_reference = $request->lab_reference ?? $productAssembly->lab_reference;
            $productAssembly->approved_by_id = $request->approved_by_id ?? $productAssembly->approved_by_id;
            $productAssembly->approved_at = $request->approved_at ?? $productAssembly->approved_at;
            $productAssembly->current_state = $request->current_state ?? $productAssembly->current_state;
            $productAssembly->status = $request->status ?? $productAssembly->status;
            $productAssembly->save();

            // Update item lists
            if ($request->has('raw_products')) {
                $rawProducts = $request->raw_products;
                $rawProductIds = collect($rawProducts)->pluck('raw_product_id');

                foreach ($rawProducts as $rawProduct) {
                    $productAssemblyItem = $productAssembly->productAssemblyItems()->where('raw_product_id', $rawProduct['raw_product_id'])->first();

                    if ($productAssemblyItem) {
                        $productAssemblyItem->update([
                            'lab_reference' => $request->lab_reference ?? null,
                            'quantity' => $rawProduct['quantity'],
                            'unit_id' => $rawProduct['unit_id'],
                            'cost' => $rawProduct['unit_price'],
                            'total' => $rawProduct['unit_price'] * $rawProduct['quantity'],
                            'subunit_id' => $rawProduct['subunit_id'] ?? null,
                            'percentage' => $rawProduct['percentage'] ?? null,
                        ]);
                    } else {
                        $productAssembly->productAssemblyItems()->create([
                            'lab_reference' => $request->lab_reference ?? null,
                            'raw_product_id' => $rawProduct['raw_product_id'],
                            'quantity' => $rawProduct['quantity'],
                            'unit_id' => $rawProduct['unit_id'],
                            'cost' => $rawProduct['unit_price'],
                            'total' => $rawProduct['unit_price'] * $rawProduct['quantity'],
                            'subunit_id' => $rawProduct['subunit_id'] ?? null,
                            'percentage' => $rawProduct['percentage'] ?? null,
                        ]);
                    }
                }

                // Remove items that are no longer in the list
                $removableProductAssemblyItems = $productAssembly->productAssemblyItems()->whereNotIn('raw_product_id', $rawProductIds)->get();
                foreach ($removableProductAssemblyItems as $removableProductAssemblyItem) {
                    $removableProductAssemblyItem->delete();
                }
            }

            // Handle attachments if provided
            if ($request->has('attachments') && is_array($request->attachments)) {
                foreach ($request->attachments as $attachment) {
                    if (isset($attachment['file']) || isset($attachment['document'])) {
                        $file = $attachment['file'] ?? $attachment['document'];
                        $fileId = uploadMedia($file, 'product_assembly');
                        
                        if ($fileId) {
                            $productAssembly->attachments()->create([
                                'name' => $attachment['name'],
                                'file_id' => $fileId,
                                'source_id' => $productAssembly->id,
                                'source_type' => ProductAssembly::class,
                                'attachment_for' => 'product_assembly',
                                'description' => $attachment['description'] ?? null,
                            ]);
                        }
                    }
                }
            }

            // Record activity
            $this->recordActivity($productAssembly, 'Product Assembly updated: ' . $productAssembly->formula_name, EventTypeEnum::UPDATED->value);

            return $productAssembly->load(['category', 'productAssemblyItems', 'colorCode', 'attachments']);
        }, 'Product Assembly Updated', 'Product Assembly Update Failed');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            if ($request->ids) {
                foreach ($request->ids as $id) {
                    $productAssembly = ProductAssembly::find($id);
                    
                    // Check if the Product Assembly is used in any productions
                    $productionCount = $productAssembly->productions()->count();
                    
                    if ($productionCount > 0) {
                        throw new \Exception('Product Assembly "' . $productAssembly->formula_name . '" cannot be deleted because it is used in ' . $productionCount . ' production(s).');
                    }

                    // Delete the assembly items first
                    $productAssemblyItems = $productAssembly->productAssemblyItems()->get();
                    foreach ($productAssemblyItems as $productAssemblyItem) {
                        $productAssemblyItem->delete();
                    }
                    
                    // Delete attachments
                    $productAssembly->attachments()->delete();
                    
                    // Record activity
                    $this->recordActivity($productAssembly, 'Product Assembly deleted: ' . $productAssembly->formula_name, EventTypeEnum::DELETED->value);
                    
                    $productAssembly->delete();
                }
            }
        }, 'Product Assembly Deleted', 'Product Assembly Deletion Failed');
    }

    public function assemblyItems(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            $productAssemblyItems = $productAssembly->productAssemblyItems()->with(['product', 'unit'])->get();

            $goodReceiveNotes = GoodReceiveNote::query()->with('rawProducts')->get();
            $productions = Production::with('productionItems', 'productAssembly')->get();

            foreach ($productAssemblyItems as $productAssemblyItem) {
                 $productAssemblyItem->total_purchases = $productAssemblyItem->product->opening_stock;
                 $productAssemblyItem->main_uom = $productAssemblyItem->unit->short_name;
                 $productAssemblyItem->product_full_name = $productAssemblyItem->product->title . ' (' . $productAssemblyItem->product->item_code . ')';
                 foreach ($goodReceiveNotes as $goodReceiveNote) {
                     foreach ($goodReceiveNote->rawProducts as $item) {
                         if ($item->raw_product_id == $productAssemblyItem->raw_product_id)
                             $productAssemblyItem->total_purchases += $item->received_quantity;
                     }
                 }
                 $productAssemblyItem->available_stock = $productAssemblyItem->total_purchases;
                 $productAssemblyItem->used_stock = 0;
                 foreach ($productions as $production) {
                     foreach ($production->productionItems as $item) {
                         if ($item->raw_product_id == $productAssemblyItem->raw_product_id) {
                             $productAssemblyItem->available_stock -= $item->quantity * $production->no_of_quantity;
                             $productAssemblyItem->used_stock += $item->quantity * $production->no_of_quantity;
                         }
                     }
                 }
             }
            return $productAssemblyItems;
        }, 'Product Assembly Items', 'Product Assembly Items Error');
    }

    public function getProductAssemblyForPrint(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $productAssemblies = ProductAssembly::with(['category', 'productAssemblyItems.product', 'productAssemblyItems.unit', 'colorCode'])
                ->active()
                ->where('id', $request->ids)
                ->get();
            if ($request->type === 'label') {
                $message = 'Product Assembly Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Product Assembly Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($productAssemblies as $productAssembly) {
                $this->recordActivity($productAssembly, $message, $event);
            }
            return $productAssemblies;
        }, 'Product Assembly List', 'Product Assembly List Error');
    }

    public function trashItems(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return ProductAssembly::with(['category', 'productAssemblyItems.product', 'productAssemblyItems.unit', 'colorCode'])
                ->onlyTrashed()
                ->get();
        }, 'Product Assembly Trashed List', 'Product Assembly Trashing List Error');
    }

    public function restore(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            if ($request->ids) {
                foreach ($request->ids as $id) {
                    $productAssembly = ProductAssembly::onlyTrashed()->find($id);
                    $productAssembly->restore();
                    $productAssemblyItems = $productAssembly->productAssemblyItems()->onlyTrashed()->get();
                    foreach ($productAssemblyItems as $productAssemblyItem) {
                        $productAssemblyItem->restore();
                    }
                }
            }
        }, 'Product Assembly Restored', 'Product Assembly Restoration Failed');
    }

    public function storeLabReference(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $productAssembly = ProductAssembly::query()->find($request->product_assembly_id);
            $rawProducts = $request->raw_products;
            foreach ($rawProducts as $rawProduct) {
                $productAssembly->productAssemblyItems()->create([
                    'lab_reference' => $request->lab_reference ?? null,
                    'raw_product_id' => $rawProduct['raw_product_id'],
                    'quantity' => $rawProduct['quantity'],
                    'unit_id' => $rawProduct['unit_id'],
                    'cost' => $rawProduct['unit_price'] * $rawProduct['quantity'],
                    'total' => $rawProduct['unit_price'] * $rawProduct['quantity'],
                ]);
            }

            return true;
        }, 'Lab Reference Added', 'Lab Reference Addition Failed');
    }

    /**
     * Archive the specified product assembly.
     */
    public function archive(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $productAssembly = ProductAssembly::findOrFail($request->id);
            $productAssembly->status = 'archived';
            $productAssembly->save();

            // Record activity
            $this->recordActivity($productAssembly, 'Product Assembly archived: ' . $productAssembly->formula_name, EventTypeEnum::UPDATED->value);

            return $productAssembly;
        }, 'Product Assembly Archived', 'Product Assembly Archive Failed');
    }

    /**
     * Get cost optimization data for all formulas
     */
    public function getCostOptimization()
    {
        return $this->doDBTransaction(function () {
            $formulas = ProductAssembly::with(['productAssemblyItems.product'])
                ->where('status', 'completed')
                ->get();

            $optimizationData = [];

            foreach ($formulas as $formula) {
                $currentTotalCost = 0;
                $optimizedTotalCost = 0;
                $itemsData = [];

                foreach ($formula->productAssemblyItems as $item) {
                    $currentCost = $item->cost;
                    $valuatedPrice = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                    $currentTotalCost += $currentCost * $item->quantity;
                    $optimizedTotalCost += $valuatedPrice * $item->quantity;

                    $itemsData[] = [
                        'id' => $item->id,
                        'raw_product_id' => $item->raw_product_id,
                        'raw_product_name' => $item->product->title ?? 'Unknown',
                        'quantity' => $item->quantity,
                        'current_cost' => $currentCost,
                        'valuated_price' => $valuatedPrice,
                        'price_variance' => $valuatedPrice - $currentCost,
                        'total_current_cost' => $currentCost * $item->quantity,
                        'total_optimized_cost' => $valuatedPrice * $item->quantity
                    ];
                }

                $averageCost = count($formula->productAssemblyItems) > 0 
                    ? $currentTotalCost / count($formula->productAssemblyItems) 
                    : 0;

                $priceVariance = $optimizedTotalCost - $currentTotalCost;

                $optimizationData[] = [
                    'id' => $formula->id,
                    'formula_name' => $formula->formula_name,
                    'formula_code' => $formula->formula_code,
                    'current_total_cost' => $currentTotalCost,
                    'optimized_total_cost' => $optimizedTotalCost,
                    'average_cost' => $averageCost,
                    'price_variance' => $priceVariance,
                    'variance_percentage' => $currentTotalCost > 0 ? ($priceVariance / $currentTotalCost) * 100 : 0,
                    'items' => $itemsData
                ];
            }

            return $optimizationData;
        }, 'Cost Optimization Data Retrieved', 'Cost Optimization Data Retrieval Failed');
    }

    /**
     * Optimize prices for a specific formula
     */
    public function optimizePrice(Request $request, ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($request, $productAssembly) {
            $updatedItems = [];
            $totalOldCost = 0;
            $totalNewCost = 0;

            foreach ($productAssembly->productAssemblyItems as $item) {
                $oldCost = $item->cost;
                $newCost = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                
                $totalOldCost += $oldCost * $item->quantity;
                $totalNewCost += $newCost * $item->quantity;

                $item->update([
                    'cost' => $newCost,
                    'total' => $newCost * $item->quantity
                ]);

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

            // Record activity
            $this->recordActivity($productAssembly, 'Formula prices optimized: ' . $productAssembly->formula_name, EventTypeEnum::UPDATED->value);

            return [
                'formula_id' => $productAssembly->id,
                'formula_name' => $productAssembly->formula_name,
                'total_old_cost' => $totalOldCost,
                'total_new_cost' => $totalNewCost,
                'cost_difference' => $totalNewCost - $totalOldCost,
                'updated_items' => $updatedItems
            ];
        }, 'Formula Prices Optimized', 'Formula Price Optimization Failed');
    }

    /**
     * Get cost analysis by formula_id (frontend sends formula_id as product_assembly_id)
     */
    public function getCostByFormula(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Frontend sends formula_id as product_assembly_id field
            $formulaId = $request->product_assembly_id;
            
            $request->validate([
                'product_assembly_id' => 'required|exists:formulations,id',
                'lab_reference_id' => 'nullable|exists:lab_references,id'
            ]);

            // Get formulation with current version and ingredients
            $formulation = Formulation::with([
                'currentVersion.ingredients.rawProduct'
            ])->find($formulaId);

            if (!$formulation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Formula not found',
                    'error' => "Formulation with ID {$formulaId} does not exist"
                ], 422);
            }

            if (!$formulation->currentVersion) {
                return response()->json([
                    'success' => false,
                    'message' => 'No current version found for formula',
                    'error' => "Formulation {$formulaId} does not have a current version"
                ], 422);
            }

            $items = [];
            $totalCurrentCost = 0;
            $totalValuatedCost = 0;

            foreach ($formulation->currentVersion->ingredients as $ingredient) {
                $rawProduct = $ingredient->rawProduct;
                if (!$rawProduct) continue;

                $currentCost = $rawProduct->cost ?? 0;
                $valuatedPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                $currentTotal = $currentCost * $ingredient->quantity;
                $valuatedTotal = $valuatedPrice * $ingredient->quantity;
                
                $totalCurrentCost += $currentTotal;
                $totalValuatedCost += $valuatedTotal;

                $items[] = [
                    'id' => $ingredient->id,
                    'raw_product_id' => $rawProduct->id,
                    'raw_product_name' => $rawProduct->name,
                    'quantity' => $ingredient->quantity,
                    'unit' => $rawProduct->unit->name ?? 'Unit',
                    'current_cost' => round($currentCost, 4),
                    'valuated_price' => round($valuatedPrice, 4),
                    'current_total_cost' => round($currentTotal, 2),
                    'valuated_total_cost' => round($valuatedTotal, 2),
                    'cost_difference' => round($valuatedTotal - $currentTotal, 2)
                ];
            }

            return [
                'success' => true,
                'data' => [
                    'formula_id' => $formulation->id,
                    'formula_name' => $formulation->formula_name,
                    'formula_code' => $formulation->formula_code,
                    'version' => $formulation->currentVersion->version,
                    'items' => $items,
                    'total_current_cost' => round($totalCurrentCost, 2),
                    'total_valuated_cost' => round($totalValuatedCost, 2),
                    'total_cost_difference' => round($totalValuatedCost - $totalCurrentCost, 2),
                    'item_count' => count($items)
                ]
            ];
        }, 'Cost analysis retrieved successfully.', 'Failed to retrieve cost analysis.');
    }

    /**
     * Get detailed cost analysis for a specific formula
     */
    public function getCostAnalysis(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            $items = [];
            $totalCurrentCost = 0;
            $totalValuatedCost = 0;

            foreach ($productAssembly->productAssemblyItems as $item) {
                $currentCost = $item->cost;
                $valuatedPrice = getValuatedUnitPrice($item->raw_product_id, 'opening_price');
                $currentTotal = $currentCost * $item->quantity;
                $valuatedTotal = $valuatedPrice * $item->quantity;
                
                $totalCurrentCost += $currentTotal;
                $totalValuatedCost += $valuatedTotal;

                $items[] = [
                    'id' => $item->id,
                    'raw_product_id' => $item->raw_product_id,
                    'raw_product_name' => $item->product->title ?? 'Unknown',
                'item_code' => $item->product->item_code ?? '',
                'quantity' => $item->quantity,
                'unit' => $item->product->unit->short_name ?? '',
                    'current_unit_cost' => $currentCost,
                    'valuated_unit_price' => $valuatedPrice,
                    'current_total_cost' => $currentTotal,
                    'valuated_total_cost' => $valuatedTotal,
                    'price_variance' => $valuatedPrice - $currentCost,
                    'total_variance' => $valuatedTotal - $currentTotal,
                    'variance_percentage' => $currentCost > 0 ? (($valuatedPrice - $currentCost) / $currentCost) * 100 : 0
                ];
            }

            return [
                'formula_id' => $productAssembly->id,
                'formula_name' => $productAssembly->formula_name,
                'formula_code' => $productAssembly->formula_code,
                'status' => $productAssembly->status,
                'total_current_cost' => $totalCurrentCost,
                'total_valuated_cost' => $totalValuatedCost,
                'total_variance' => $totalValuatedCost - $totalCurrentCost,
                'total_variance_percentage' => $totalCurrentCost > 0 ? (($totalValuatedCost - $totalCurrentCost) / $totalCurrentCost) * 100 : 0,
                'items_count' => count($items),
                'items' => $items
            ];
        }, 'Cost Analysis Retrieved', 'Cost Analysis Retrieval Failed');
    }

    /**
     * Bulk update prices for multiple assembly items
     */
    public function bulkUpdatePrices(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|exists:product_assembly_items,id',
            'items.*.cost' => 'required|numeric|min:0'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $updatedItems = [];
            $totalOldCost = 0;
            $totalNewCost = 0;

            foreach ($request->items as $itemData) {
                $item = \App\Models\Manufacturing\ProductAssemblyItem::findOrFail($itemData['id']);
                $oldCost = $item->cost;
                $newCost = $itemData['cost'];
                
                $totalOldCost += $oldCost * $item->quantity;
                $totalNewCost += $newCost * $item->quantity;

                $item->update([
                    'cost' => $newCost,
                    'total' => $newCost * $item->quantity
                ]);

                $updatedItems[] = [
                    'id' => $item->id,
                    'raw_product_name' => $item->product->title ?? 'Unknown',
                    'old_cost' => $oldCost,
                    'new_cost' => $newCost,
                    'quantity' => $item->quantity,
                    'old_total' => $oldCost * $item->quantity,
                    'new_total' => $newCost * $item->quantity
                ];

                    // Record activity for each formula affected
                $this->recordActivity($item->productAssembly, 'Assembly item price updated: ' . ($item->product->title ?? 'Unknown'), EventTypeEnum::UPDATED->value);
            }

            return [
                'updated_count' => count($updatedItems),
                'total_old_cost' => $totalOldCost,
                'total_new_cost' => $totalNewCost,
                'cost_difference' => $totalNewCost - $totalOldCost,
                'updated_items' => $updatedItems
            ];
        }, 'Assembly Item Prices Updated', 'Assembly Item Price Update Failed');
    }
}
