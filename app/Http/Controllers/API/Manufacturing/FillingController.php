<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Enums\EventTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\FillingSegregationDetail;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionFilling;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use App\Models\Warehouse\ProductStock;
use App\Services\FillingCostService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FillingController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Filling::query()
                ->with([
                    'formulation',
                    'productionFillings',
                    'productionFillings.production',
                    'fillingCalculations.product'
                ])
                ->where('generation_type', 'manual')
                ->orderBy('id', 'desc')
                ->get();
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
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
            // Validate batch_calculations with quantity_to_use if provided
            if ($request->has('batch_calculations') && is_array($request->batch_calculations)) {
                // Lock productions to prevent concurrent filling operations
                $productionIds = collect($request->batch_calculations)
                    ->filter(fn($batch) => isset($batch['production_id']) && isset($batch['quantity_to_use']))
                    ->pluck('production_id')
                    ->unique()
                    ->toArray();
                
                $lockedProductions = Production::whereIn('id', $productionIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
                
                foreach ($request->batch_calculations as $batchCalculation) {
                    if (isset($batchCalculation['production_id']) && isset($batchCalculation['quantity_to_use'])) {
                        $production = $lockedProductions->get($batchCalculation['production_id']);
                        if (!$production) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Production not found',
                                'error' => "Production with ID {$batchCalculation['production_id']} does not exist"
                            ], 422);
                        }
                        
                        if ($batchCalculation['quantity_to_use'] <= 0) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Invalid quantity to use',
                                'error' => "Quantity to use must be greater than 0"
                            ], 422);
                        }
                        
                        if ($batchCalculation['quantity_to_use'] > $production->remaining_quantity) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Insufficient remaining quantity',
                                'error' => "Cannot use {$batchCalculation['quantity_to_use']} from production {$production->batch_number}. Only {$production->remaining_quantity} remaining"
                            ], 422);
                        }
                    }
                }
            }

            // Retrieve and validate the necessary accounts
            $accounts = AccountingConfiguration::query()
                ->whereIn('name', [
                    'raw_material_stock_accounting_id',
                    'produced_goods_account_id',
                    'finish_goods_account_id',
                    'wastage_account_id'
                ])
                ->get()
                ->keyBy('name');

            // Resolve the correct product_assembly_id from the production
            // The frontend sends formula_id as 'product_assembly_id'
            $formulaId = $request->product_assembly_id;
            
            // Try to get a production ID from the batch calculations to find the correct product assembly
            $firstBatch = $request->batch_calculations[0] ?? null;
            $productionId = $firstBatch['production_id'] ?? null;

            $production = null;
            if ($productionId) {
                $production = Production::find($productionId);
            } 
            
            // Fallback: find any production with this formula if specific batch lookup fails
            if (!$production) {
                $production = Production::where('formulation_id', $formulaId)->first();
            }

            if (!$production) {
                 return response()->json([
                    'success' => false,
                    'message' => 'No valid production found for this filling operation.',
                    'error' => "Could not resolve product_assembly_id from formula {$formulaId}"
                ], 422);
            }
            
            $actualProductAssemblyId = $production->product_assembly_id;

            // Create the Filling record
            $filling = Filling::query()->create([
                'product_assembly_id' => $actualProductAssemblyId,
                'formulation_id' => $formulaId,
                'filling_code' => generateCode('filling')['filling'],
                'filling_date' => $request->filling_date,
                'filling_time' => $request->filling_time,
                'filling_shift_id' => $request->filling_shift_id,
                'has_wastage' => $request->has_wastage ?? 0,
                'batch_usage_order' => $request->usage_order ?? 'first-in-first-out',
                'is_active' => 1,
            ]);

            $batchCalculations = collect($request->batch_calculations);
            // Sort the batch calculations based on the usage order
            $batchCalculations = $filling->batch_usage_order === 'last-in-first-out'
                ? $batchCalculations->sortByDesc('created_at')
                : $batchCalculations->sortBy('created_at');


          	//dd($batchCalculations);
            $fillingCalculations = collect($request->filling_calculation);
            $storingStrategy = [];
            foreach ($batchCalculations as $batchCalculation) {
//                dd($batchCalculation);
                foreach ($fillingCalculations as $fillingCalculation) {
                    $storingStrategy[] = [
                        'filling_id' => $filling->id,
                        'product_assembly_id' => $request->product_assembly_id,
                        'production_id' => $batchCalculation['production_id'],
                        'batch_number' => $batchCalculation['batch_number'],
                        'raw_product_id' => $fillingCalculation['raw_product_id'],
                        'unit_id' => $fillingCalculation['unit_id'],
                        'unit_price' => $fillingCalculation['unit_price'],
                        'retail_price' => $fillingCalculation['retail_price'],
                        'capacity' => $fillingCalculation['capacity'],
                        "parts" => $this->divideNumber($batchCalculation['used'], $fillingCalculation['capacity'])
                    ];
                }
            }

          	// dd($batchCalculations, $storingStrategy);

            $fillingCalculationArr = [];
            foreach ($storingStrategy as $item) {
                $arr = [
                    'filling_id' => $item['filling_id'],
                    'product_assembly_id' => $item['product_assembly_id'],
                    'production_id' => $item['production_id'],
                    'batch_number' => $item['batch_number'],
                    'raw_product_id' => $item['raw_product_id'],
                    'unit_id' => $item['unit_id'],
                    'unit_price' => $item['unit_price'],
                    'retail_price' => $item['retail_price'],
                    'capacity' => $item['capacity'],
                    'filling_quantity' => 0,
                    'required_quantity' => 0,
                    'has_segregation' => 0,
                ];

                $mixedFillingQuantity = 0;
                $i = 1;
                foreach ($item['parts'] as $part) {
                    if ($part < $item['capacity']) {
                        $mixedFillingQuantity += $part;
                        break;
                    } else {
                        $arr['filling_quantity'] += $part;
                        $arr['required_quantity'] = $i;
                        $i++;
                    }
                }
                $arr['total_cost'] = $item['unit_price'] * $arr['required_quantity'];

                $fillingCalculationArr[$arr['production_id'] . '-' . $arr['batch_number']] = $arr;

                if ($mixedFillingQuantity > 0) {
                    $fillingCalculationArr[$arr['production_id'] . '-' . $arr['batch_number'] . '-mixed'] = [
                        'filling_id' => $item['filling_id'],
                        'product_assembly_id' => $item['product_assembly_id'],
                        'production_id' => $item['production_id'],
                        'batch_number' => $item['batch_number'],
                        'raw_product_id' => $item['raw_product_id'],
                        'unit_id' => $item['unit_id'],
                        'unit_price' => $item['unit_price'],
                        'retail_price' => $item['retail_price'],
                        'capacity' => $item['capacity'],
                        'filling_quantity' => $mixedFillingQuantity,
                        'required_quantity' => 1,
                        'total_cost' => $item['unit_price'] * 1,
                        'has_segregation' => 1,
                    ];
                }
            }

            $finalCalculations = [];
            $mixedFillingDetails = [];
            $totalProducedGoodsCost = [];
            $totalFillingQuantity = 0;
            foreach ($fillingCalculationArr as $key => $value) {
                if (isset($totalProducedGoodsCost[$value['production_id']])) {
                    $totalProducedGoodsCost[$value['production_id']]['filledQuantity'] += $value['filling_quantity'];
                } else {
                    $totalProducedGoodsCost[$value['production_id']] = [
                        'production_id' => $value['production_id'],
                        'filledQuantity' => $value['filling_quantity']
                    ];
                }

                // Check if the current entry is mixed
                if (strpos($key, 'mixed') !== false) {
                    $mixedFillingDetails[] = [
                        'filling_id' => $value['filling_id'],
                        'product_assembly_id' => $value['product_assembly_id'],
                        'production_id' => $value['production_id'],
                        'batch_number' => $value['batch_number'],
                        'raw_product_id' => $value['raw_product_id'],
                        'quantity' => $value['filling_quantity'],
                    ];
                    // If 'mixed' entry exists in finalCalculations, aggregate the quantities
                    if (isset($finalCalculations['mixed'])) {
                        // Aggregate only the filling_quantity
                        $finalCalculations['mixed']['filling_quantity'] += $value['filling_quantity'];
                    } else {
                        // Initialize 'mixed' entry in finalCalculations
                        $finalCalculations['mixed'] = $value;
                    }
                } else {
                    // Add non-mixed entries directly to finalCalculations
                    $finalCalculations[$key] = $value;
                }

                $totalFillingQuantity += $value['filling_quantity'];
            }

            $filling->update(['filling_quantity' => $totalFillingQuantity]);

            foreach ($totalProducedGoodsCost as $item) {
                $production = Production::query()
                    ->with(['productAssembly.productAssemblyItems', 'formulationVersion.ingredients.rawProduct'])
                    ->find($item['production_id']);
                
                $formulaCost = 0;
                
                if ($production->productAssembly) {
                    $formulaCost = $production->productAssembly->productAssemblyItems
                        ->where('lab_reference', $production->lab_reference)
                        ->sum('total');
                } elseif ($production->formulationVersion) {
                    // Calculate cost based on formulation version ingredients
                    foreach ($production->formulationVersion->ingredients as $ingredient) {
                        $rawProductCost = $ingredient->rawProduct->cost ?? 0;
                        $formulaCost += ($rawProductCost * $ingredient->quantity);
                    }
                }

                // Get quantity_to_use from batch_calculations or fallback to filledQuantity
                $quantityToUse = $item['filledQuantity']; // Default fallback
                foreach ($batchCalculations as $batchCalculation) {
                    if ($batchCalculation['production_id'] == $production->id) {
                        // Use 'used' quantity from payload if provided, otherwise fallback to filledQuantity
                        // 'quantity_to_use' in payload represents available batch quantity, not consumption
                        $quantityToUse = isset($batchCalculation['used']) 
                            ? $batchCalculation['used'] 
                            : $item['filledQuantity'];
                        break;
                    }
                }

                // Create ProductionFilling with quantity tracking
                ProductionFilling::query()->create([
                    'filling_id' => $filling->id,
                    'production_id' => $production->id,
                    'product_assembly_id' => $request->product_assembly_id,
                    'quantity_used' => $quantityToUse,
                    'remaining_before_use' => $production->remaining_quantity,
                    'remaining_after_use' => max(0, $production->remaining_quantity - $quantityToUse)
                ]);

                $this->updateProductionDetails(
                    $filling,
                    $production,
                    $item['filledQuantity'],
                    $quantityToUse,
                    $request,
                    $accounts['wastage_account_id']
                );

                // ✅ DOUBLE-ENTRY: Transfer value from Produced Goods to Finished Goods
                // When produced goods are consumed in filling, the value transfers to finished goods
                $producedGoodsCostTransfer = $formulaCost * $item['filledQuantity'];
                
                // CREDIT: Produced Goods (decrease asset - produced goods consumed)
                $this->doAccountTransaction(
                    $accounts['produced_goods_account_id']->account_id,
                    $accounts['produced_goods_account_id']->decrease, // credit
                    'Production with batch ' . $production->batch_number . ' used in filling - produced goods consumed',
                    $producedGoodsCostTransfer,
                    'filling',
                    Filling::class,
                    $filling->id
                );
                
                // DEBIT: Finished Goods (increase asset - value transferred from produced goods)
                $this->doAccountTransaction(
                    $accounts['finish_goods_account_id']->account_id,
                    $accounts['finish_goods_account_id']->increase, // debit
                    'Production with batch ' . $production->batch_number . ' used in filling - value transferred to finished goods',
                    $producedGoodsCostTransfer,
                    'filling',
                    Filling::class,
                    $filling->id
                );
            }

            // Ensure the mixed entry has the correct 'filling_quantity' and update other details
            if (isset($finalCalculations['mixed'])) {
                // Aggregate the `filling_quantity` without exceeding the total mixed capacity
                $finalCalculations['mixed']['filling_quantity'] = min($finalCalculations['mixed']['filling_quantity'], $finalCalculations['mixed']['capacity']);

                // Update required quantity
                $finalCalculations['mixed']['required_quantity'] = intdiv($finalCalculations['mixed']['filling_quantity'], $finalCalculations['mixed']['capacity']);

                // Calculate total cost based on the updated required quantity
                $finalCalculations['mixed']['total_cost'] = $finalCalculations['mixed']['unit_price'] * $finalCalculations['mixed']['required_quantity'];

                // Adjust other details as necessary
                $finalCalculations['mixed']['has_segregation'] = 1;
            }

            // Filter out entries with zero filling_quantity
            $finalCalculations = array_filter($finalCalculations, function ($value) {
                return $value['filling_quantity'] > 0;
            });

            // Now $finalCalculations contains only items with a filling_quantity greater than zero
            $goodsCastings = [];
            foreach ($finalCalculations as $key => $finalCalculation) {

                $rawProductDetail = RawProduct::query()->find($finalCalculation['raw_product_id']);
                $valuationPrice = getValuatedUnitPrice($rawProductDetail->id, 'opening_price');
                if (isset($goodsCastings[$rawProductDetail->id])) {
                    $goodsCastings[$rawProductDetail->id]['cost'] += $valuationPrice * $finalCalculation['required_quantity'];
                    $goodsCastings[$rawProductDetail->id]['filledQuantity'] += $finalCalculation['filling_quantity'];
                    $goodsCastings[$rawProductDetail->id]['requiredQuantity'] += $finalCalculation['required_quantity'];
                } else {
                    $goodsCastings[$rawProductDetail->id] = [
                        'production_id' => $finalCalculation['production_id'],
                        'item' => $rawProductDetail,
                        'capacity' => $finalCalculation['capacity'],
                        'cost' => $valuationPrice * $finalCalculation['required_quantity'],
                        'filledQuantity' => $finalCalculation['filling_quantity'],
                        'requiredQuantity' => $finalCalculation['required_quantity']
                    ];
                }

                $fillingItemDetail = $filling->fillingCalculations()->create($finalCalculation);

                $rawProductStockDetail = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('raw_product_id', $fillingItemDetail->raw_product_id)
                    ->first();

                /* Maintaining the filling quantity stock */
                if ($rawProductStockDetail) {
                    $remainingQuantities = $rawProductStockDetail->quantity - $fillingItemDetail->required_quantity;
                    $rawProductStockDetail->update([
                        'quantity' => $remainingQuantities,
                        'stock_status' => $remainingQuantities > 0 ? 'in_stock' : 'out_of_stock',
                    ]);
                }

                if (strpos($key, 'mixed') !== false) {
                    if (sizeof($mixedFillingDetails) > 0) {
                        foreach ($mixedFillingDetails as $mixedFillingDetail) {
                            FillingSegregationDetail::query()->create([
                                'filling_calculation_id' => $fillingItemDetail->id,
                                ...$mixedFillingDetail
                            ]);
                        }
                    }
                }
            }

            foreach ($goodsCastings as $item) {
                // Get production for stock management
                $production = Production::query()->find($item['production_id']);
                
                // ✅ DOUBLE-ENTRY: Transfer packing materials cost to Finished Goods
                // Packing materials (drums, containers) are consumed and their value is added to finished goods
                // Note: The produced goods cost was already transferred in the previous loop
                
                $packingMaterialsCost = $item['cost']; // Cost of packing materials (drums/containers)
                
                if ($packingMaterialsCost > 0) {
                    // DEBIT: Finished Goods (increase asset - packing materials value added)
                    $this->doAccountTransaction(
                        $accounts['finish_goods_account_id']->account_id,
                        $accounts['finish_goods_account_id']->increase, // debit
                        'Packing material ' . $item['item']->title . ' (qty: ' . $item['requiredQuantity'] . ') added to finished goods',
                        $packingMaterialsCost,
                        'filling',
                        Filling::class,
                        $filling->id
                    );

                    // CREDIT: Raw Materials/Inventory-Items (decrease asset - packing materials consumed)
                    $this->doAccountTransaction(
                        $accounts['raw_material_stock_accounting_id']->account_id,
                        $accounts['raw_material_stock_accounting_id']->decrease, // credit
                        'Packing material ' . $item['item']->item_code . ' consumed in filling',
                        $packingMaterialsCost,
                        'filling',
                        Filling::class,
                        $filling->id
                    );
                }


                /* Maintaining the finish goods stock */
                Log::info('Filling: Looking for finish goods stock', [
                    'raw_product_id' => $item['item']->id,
                    'product_assembly_id' => $production->product_assembly_id,
                    'batch_number' => $production->batch_number,
                    'capacity' => $item['capacity'],
                    'required_quantity' => $item['requiredQuantity']
                ]);

                $finishGoodsStock = ProductStock::query()
                    ->where('stock_type', 'finish_goods')
                    ->where('raw_product_id', $item['item']->id)
                    ->where('product_assembly_id', $production->product_assembly_id)
                    ->where('batch_number', $production->batch_number)
                    ->where('capacity', $item['capacity'])
                    ->first();

                Log::info('Filling: Found finish goods stock', [
                    'found' => $finishGoodsStock ? true : false,
                    'current_quantity' => $finishGoodsStock ? $finishGoodsStock->quantity : null,
                    'current_status' => $finishGoodsStock ? $finishGoodsStock->stock_status : null
                ]);

//                dd($item['item'], $item['requiredQuantity']);
                if ($finishGoodsStock) {
                    $newQuantity = $finishGoodsStock->quantity + $item['requiredQuantity'];
                    $finishGoodsStock->update([
                        'quantity' => $newQuantity,
                    ]);
                    Log::info('Filling: Updated existing finish goods stock', [
                        'old_quantity' => $finishGoodsStock->quantity,
                        'new_quantity' => $newQuantity,
                        'added_quantity' => $item['requiredQuantity']
                    ]);
                } else {
                    $newStock = ProductStock::query()->create([
                        'stock_type' => 'finish_goods',
                        'raw_product_id' => $item['item']->id,
                        'product_assembly_id' => $production->product_assembly_id,
                        'production_id' => $production->id,
                        'batch_number' => $production->batch_number,
                        'sub_unit_id' => Unit::query()->where('name', 'KG')->first()->id,
                        'quantity' => $item['requiredQuantity'],
                        'capacity' => $item['capacity'],
                        'stock_status' => 'in_stock',
                    ]);
                    Log::info('Filling: Created new finish goods stock', [
                        'new_stock_id' => $newStock->id,
                        'quantity' => $item['requiredQuantity'],
                        'capacity' => $item['capacity']
                    ]);
                }
            }

            /* Filling Items */
            $fillingItems = collect($request->filling_items);

            $fillingItems->each(function ($item) use ($filling, &$totalProductions) {
                $filling->fillingItems()->create([
                    'product_assembly_id' => $item['product_assembly_id'],
                    'production_id' => $item['production_id'],
                    'batch_number' => $item['batch_number'],
                    'raw_product_id' => $item['raw_product_id'],
                    'unit_id' => $item['unit_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_price'],
                    'available_quantity' => $item['available_quantity'],
                    'required_quantity' => $item['required_quantity'],
                    'total_cost' => $item['sub_total'],
                ]);
            });
            
            // Load relationships for detailed response
            $filling->load([
                'formulation',
                'productionFillings.production',
                'fillingCalculations.product'
            ]);
            
            return $filling;
        }, 'Filling created successfully.', 'Filling creation failed.');
    }

    private function updateProductionDetails($filling, $production, $usedQuantity, $quantityToUse, $request, $wastageAccount)
    {
        // Fetch the latest production quantity details
        $productionQuantityDetails = $production->productionQuantityDetails()->latest()->first();

        // Calculate the total used quantity including the current batch
        $totalUsedQuantity = $productionQuantityDetails
            ? $productionQuantityDetails->used_quantity + $usedQuantity
            : $usedQuantity;

        // Ensure the used quantity does not exceed the total available quantity
        $totalUsedQuantity = min($totalUsedQuantity, $production->no_of_quantity);

        // Calculate the remaining quantity
        $remainingQuantity = $production->no_of_quantity - $totalUsedQuantity;

        // Update production remaining_quantity using quantity_to_use
        $newRemainingQuantity = max(0, $production->remaining_quantity - $quantityToUse);
        $production->update(['remaining_quantity' => $newRemainingQuantity]);
        // Store the updated production details
        $quantityData = [
            'production_id' => $production->id,
            'total_quantity' => $production->no_of_quantity,
            'remaining_quantity' => $remainingQuantity,
            'used_quantity' => $usedQuantity,
            'status' => 'used'
        ];

        /* Maintaining the produced goods stock */
        Log::info('Filling: Looking for produced goods stock to reduce', [
            'product_assembly_id' => $production->product_assembly_id,
            'batch_number' => $production->batch_number,
            'used_quantity' => $usedQuantity
        ]);

        $productGoods = ProductStock::query()
            ->where('stock_type', 'produced_goods')
            ->where('product_assembly_id', $production->product_assembly_id)
            ->where('batch_number', $production->batch_number)
            ->first();

        Log::info('Filling: Found produced goods stock', [
            'found' => $productGoods ? true : false,
            'current_quantity' => $productGoods ? $productGoods->quantity : null,
            'current_status' => $productGoods ? $productGoods->stock_status : null
        ]);

        if ($productGoods) {
            $remainingProducedGoods = $productGoods->quantity - $usedQuantity;
            $productGoods->update([
                'quantity' => $remainingProducedGoods,
                'stock_status' => $remainingProducedGoods > 0 ? 'in_stock' : 'out_of_stock',
            ]);
            Log::info('Filling: Reduced produced goods stock', [
                'old_quantity' => $productGoods->quantity,
                'new_quantity' => $remainingProducedGoods,
                'reduced_quantity' => $usedQuantity,
                'new_status' => $remainingProducedGoods > 0 ? 'in_stock' : 'out_of_stock'
            ]);
        } else {
            Log::warning('Filling: No produced goods stock found to reduce', [
                'product_assembly_id' => $production->product_assembly_id,
                'batch_number' => $production->batch_number
            ]);
        }

        // Insert the production quantity details
        $production->productionQuantityDetails()->create($quantityData);

        // Update the production status based on the remaining quantity
        if ($remainingQuantity == 0) {
            $production->update(['status' => StatusEnum::Completed->value]);
        } elseif ($remainingQuantity > 0 && $remainingQuantity < $production->no_of_quantity) {
            if ($request->has_wastage) {
                $this->handleWastage($filling, $production, $remainingQuantity, $request, $wastageAccount);
            } else {
                $production->update(['status' => StatusEnum::Partial->value]);
            }
        }
    }

    private function divideNumber($number, $divisor)
    {
        // Calculate the total quotient and remainder
        $quotient = floor($number / $divisor); // This gives the number of full parts
        $remainder = $number - ($quotient * $divisor); // This calculates the remainder precisely

        // Initialize an array with `quotient` number of parts each of value `divisor`
        $partsArray = array_fill(0, $quotient, $divisor);

        // Add remainder as a part if it is significant (greater than a very small threshold)
        if ($remainder > 0) {
            $partsArray[] = $remainder;
        }

        return $partsArray;
    }

    private function handleWastage($filling, $production, $remainingQuantity, $request, $wastageAccount)
    {
        $production->wastage()->create([
            'production_id' => $production->id,
            'product_assembly_id' => $request->product_assembly_id,
            'no_of_quantity' => $remainingQuantity,
            'batch_number' => $production->batch_number,
        ]);

        // Calculate wastage cost using formulation or product assembly
        $formulaCost = 0;
        
        if ($production->productAssembly) {
            $formulaCost = $production->productAssembly->productAssemblyItems->sum('total');
        } elseif ($production->formulationVersion) {
            // Calculate cost based on formulation version ingredients
            foreach ($production->formulationVersion->ingredients as $ingredient) {
                $rawProductCost = $ingredient->rawProduct->cost ?? 0;
                $formulaCost += ($rawProductCost * $ingredient->quantity);
            }
        }
        
        $wastageCost = $remainingQuantity * $formulaCost;

        if ($wastageCost > 0) {
            $this->doAccountTransaction(
                $wastageAccount->account_id,
                $wastageAccount->increase,
                'Production with batch number ' . $production->batch_number . ' used in filling ' . $filling->filling_code . ' has wastage ',
                $wastageCost,
                'filling',
                Filling::class,
                $filling->id
            );
        }

        $production->update(['status' => StatusEnum::Completed->value]);
    }

    private function logTransfer($fromProductionId, $toProductionId, $quantity)
    {
        // Implement your logging logic here
    }

    /**
     * Display the specified resource.
     */
    public function show(Filling $filling)
    {
        return $this->doDBTransaction(function () use ($filling) {
            return Filling::query()
                ->with([
                    'fillingCalculations.productAssembly.productAssemblyItems',
                    'fillingCalculations.product',
                    'fillingCalculations.unit',
                    'fillingItems.production',
                    'productionFillings'
                ])
                ->find($filling->id);
        }, 'Filling retrieved successfully.', 'Filling retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Filling $filling)
    {
        return $this->doDBTransaction(function () use ($filling) {
            return Filling::query()
                ->with('production', 'createdBy', 'fillingCalculations', 'updatedBy', 'fillingItems')
                ->find($filling->id);
        }, 'Filling retrieved successfully.', 'Filling retrieval failed.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Filling $filling)
    {

    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Filling $filling)
    {
        //
    }

    public function pendingFillings()
    {
        return $this->doDBTransaction(function () {
            return Filling::query()
                ->where('generation_type', 'manual')
                ->with('production', 'fillingItems', 'fillingCalculations', 'workingShift')
                ->pending()
                ->get();
        }, 'Pending Fillings retrieved successfully.', 'Pending Fillings retrieval failed.');
    }

    /**
     * Get finished goods stock by formulation (formula) ID
     * Returns batch-grouped data with stock availability for sale invoice selection
     */
    public function byFormulation($formulationId)
    {
        return $this->doDBTransaction(function () use ($formulationId) {
            // Get all productions for this formula where filling is completed
            $productions = Production::where('formula_id', $formulationId)
                ->where('show_in_finished_goods', true)
                ->whereNotNull('filling_completed_at')
                ->whereIn('status', ['completed', 'partial', 'Completed', 'Partial'])
                ->orderBy('created_at', 'asc')
                ->get();

            Log::info("byFormulation called", [
                'formulation_id' => $formulationId,
                'productions_count' => $productions->count()
            ]);

            $remainingQuantities = [];

            foreach ($productions as $production) {
                $batchNumber = $production->batch_number;

                // Get all filled items (packaging types) for this production from ItemConsumed
                $fillingItems = \App\Models\ItemConsumed::where('production_id', $production->id)
                    ->whereHas('stage', function($q) {
                        $q->where('is_filling_stage', true);
                    })
                    ->with(['material'])
                    ->get();

                Log::info("Processing production batch", [
                    'production_id' => $production->id,
                    'batch_number' => $batchNumber,
                    'filling_items_count' => $fillingItems->count()
                ]);

                foreach ($fillingItems as $item) {
                    // Parse notes to get packaging info: "Packing: 10 kg × 5 DRUM"
                    $notes = $item->notes ?? '';
                    $kgPerUnit = $this->extractKgPerDrumFromNotes($notes);
                    $numUnits = $this->extractNumDrumsFromNotes($notes);

                    if ($numUnits <= 0) continue;

                    $rawProductId = $item->material_id;

                    // ✅ FIX: Available units = filled units - sold units
                    // The filled units come from ItemConsumed notes (e.g., "Packing: 5 kg × 4 BAG" = 4 units)
                    // Sold units come from SaleInvoiceItems for this batch/material/capacity
                    $soldUnits = \App\Models\Sale\SaleInvoiceItem::where('batch_numbers', $batchNumber)
                        ->where('raw_product_id', $rawProductId)
                        ->where('capacity', $kgPerUnit)
                        ->whereHas('saleInvoice', function($q) {
                            $q->whereNotIn('status', ['cancelled', 'draft']);
                        })
                        ->sum('delivered_quantity');

                    $availableUnits = max(0, $numUnits - $soldUnits);

                    Log::info("Stock check for packaging type", [
                        'batch_number' => $batchNumber,
                        'raw_product_id' => $rawProductId,
                        'material' => $item->material?->title,
                        'capacity_per_unit' => $kgPerUnit,
                        'total_filled' => $numUnits,
                        'sold_units' => $soldUnits,
                        'available_units' => $availableUnits
                    ]);

                    $finalStock = $availableUnits;

                    if ($finalStock > 0) {
                        if (!isset($remainingQuantities[$batchNumber])) {
                            $remainingQuantities[$batchNumber] = [
                                'batch_number' => $batchNumber,
                                'items' => []
                            ];
                        }

                        // ✅ PRIORITY 1: Check batch_sale_prices table first (prices set via Price Setup button)
                        $batchSalePrice = \App\Models\BatchSalePrice::where('production_id', $production->id)
                            ->where('raw_product_id', $item->material_id)
                            ->where('capacity', $kgPerUnit)
                            ->first();

                        $retailPrice = $batchSalePrice?->sale_price ?? 0;

                        // PRIORITY 2: Fallback to filling_calculations table if batch sale price not set
                        if ($retailPrice == 0) {
                            $fillingCalculation = \App\Models\Manufacturing\FillingCalculation::where('production_id', $production->id)
                                ->where('raw_product_id', $item->material_id)
                                ->where('capacity', $kgPerUnit)
                                ->orderBy('created_at', 'desc')
                                ->first();

                            $retailPrice = $fillingCalculation?->retail_price ?? 0;
                        }

                        // PRIORITY 3: Fallback to valuation if retail_price not set
                        if ($retailPrice == 0) {
                            if (function_exists('getValuatedUnitPrice')) {
                                $retailPrice = getValuatedUnitPrice($item->material_id, 'opening_price') ?? 0;
                            }
                            if ($retailPrice == 0) {
                                $retailPrice = $item->material?->latest_retail_price ?? $item->material?->unit_price ?? 0;
                            }
                        }

                        $unitPrice = $retailPrice;

                        // Build the item with all required fields for frontend
                        $itemData = [
                            'id' => $item->id,
                            'raw_product_id' => $rawProductId,
                            'filling_id' => null,
                            'production_id' => $production->id,
                            'formulation_id' => $formulationId,
                            'batch_number' => $batchNumber,
                            'capacity' => $kgPerUnit,
                            'required_quantity' => $numUnits,
                            'available_stock' => $availableUnits,
                            'final_stock' => $finalStock,
                            'retail_price' => $unitPrice,
                            'unit_price' => $unitPrice,
                            'product' => $item->material ? [
                                'id' => $item->material->id,
                                'title' => $item->material->title,
                                'item_code' => $item->material->item_code ?? '',
                            ] : null,
                        ];

                        $remainingQuantities[$batchNumber]['items'][] = $itemData;
                    }
                }
            }

            Log::info("byFormulation result", [
                'formulation_id' => $formulationId,
                'batches_count' => count($remainingQuantities),
                'batches' => array_keys($remainingQuantities)
            ]);

            return $remainingQuantities;
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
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
        if (preg_match('/[×x\*]\s*(\d+)\s*(?:DRUM|BAG|UNIT)/i', $notes, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    public function getAvailableBatchNumbers(ProductAssembly $productAssembly)
    {
        // Retrieve fillings and related models in one query
        return $this->doDBTransaction(function () use ($productAssembly) {
            $fillings = Filling::with([
                'createdBy',
                'updatedBy',
                'fillingCalculations.product',
                'workingShift'
            ])->where('product_assembly_id', $productAssembly->id)->get();

            // Get production fillings to link production data to fillings
            $productionFillings = ProductionFilling::with('production')->whereIn('filling_id', $fillings->pluck('id'))->get();

            // Group filling calculations by raw_product_id and batch number
            $fillingCalculations = $fillings->flatMap(function ($filling) {
                return $filling->fillingCalculations;
            })->groupBy(function ($item) use ($productionFillings) {
                // Find the production related to this filling calculation
                $productionFilling = $productionFillings->firstWhere('filling_id', $item->filling_id);
                return $item->raw_product_id . '-' . ($productionFilling ? $productionFilling->production->batch_number : 'no_batch');
            });

            // Aggregate the required quantities by raw_product_id and batch number
            $totalProduced = $fillingCalculations->mapWithKeys(function ($items, $key) {
                $latestItem = $items->sortByDesc('created_at')->first();
                $productionFilling = ProductionFilling::where('filling_id', $latestItem->filling_id)->first();
                return [
                    $key => [
                        'filling_id' => $latestItem->filling_id,
                        'raw_product_id' => $latestItem->raw_product_id,
                        'retail_price' => $latestItem->retail_price,
                        'production_id' => $productionFilling ? $productionFilling->production_id : null,
                        'batch_number' => $productionFilling ? $productionFilling->production->batch_number : 'no_batch',
                        'production' => $productionFilling ? $productionFilling->production : null,
                        'capacity' => $latestItem->capacity,
                        'totalProduced' => $items->sum('required_quantity'),
                        'totalSold' => 0 // Initialize totalSold
                    ]
                ];
            });

            // Retrieve delivery notes and related models in one query
            $allDeliveryNotes = DeliveryNote::with('deliveryNoteItems')->get();

            // Group delivery note items by raw_product_id and batch number
            $deliveryNoteItems = $allDeliveryNotes->flatMap(function ($note) {
                return $note->deliveryNoteItems;
            })->groupBy(function ($item) {
                return $item->raw_product_id . '-' . $item->batch_number;
            });

            // Aggregate the sold quantities by raw_product_id and batch number
            $totalSold = $deliveryNoteItems->mapWithKeys(function ($items, $key) {
                return [$key => $items->sum('quantity')];
            });

            // Update totalSold in totalProduced
            $totalProduced = $totalProduced->map(function ($produced, $key) use ($totalSold) {
                $produced['totalSold'] = $totalSold->get($key, 0);
                return $produced;
            });

            // Calculate available batch numbers where stock is available
            $availableBatchNumbers = $totalProduced->filter(function ($produced) {
                return $produced['totalProduced'] > $produced['totalSold'];
            })->map(function ($produced) {
                return [
                    'batch_number' => $produced['batch_number'],
                    'production_id' => $produced['production_id'],
                    'raw_product_id' => $produced['raw_product_id'],
                    'available_stock' => $produced['totalProduced'] - $produced['totalSold']
                ];
            })->values();
            return $availableBatchNumbers;
        }, 'Available batch numbers retrieved successfully.', 'Available batch numbers retrieval failed.');
    }


    public function latestRetailPrice()
    {
        $latestFillings = Filling::query()->latest()->get();
        $fillingMaterials = RawProduct::query()->where('product_type', 'filling-material')->get();

        $fillingMaterialsData = [];

        foreach ($fillingMaterials as $material) {
            foreach ($latestFillings as $latestFilling) {
                foreach ($latestFilling->fillingCalculations as $fillingItem) {
                    if ($fillingItem->raw_product_id == $material->id and !isset($fillingMaterialsData[$fillingItem->raw_product_id])) {
                        $fillingMaterialsData[$fillingItem->raw_product_id] = [
                            'raw_product_id' => $fillingItem->raw_product_id,
                            'filling_quantity' => $fillingItem->filling_quantity,
                            'retail_price' => $fillingItem->retail_price,
                            'capacity' => $fillingItem->capacity,
                        ];
                    }
                }
            }
        }

        return $fillingMaterialsData;
    }

    public function printFillings(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $fillings = Filling::query()->with('createdBy', 'updatedBy', 'fillingCalculations.productAssembly.productAssemblyItems', 'fillingItems.production', 'productionFillings')->whereIn('id', $request->ids)->get();

            if ($request->type === 'label') {
                $message = 'Fillings Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Fillings Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($fillings as $filling) {
                $this->recordActivity($filling, $message, $event);
            }
            return $fillings;
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
    }

    public function getListByProductAssembly(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return Filling::query()
                ->where(function($q) use ($request) {
                    $q->where('product_assembly_id', $request->product_assembly_id)
                      ->orWhere('formulation_id', $request->product_assembly_id);
                })
                ->with('formulation', 'fillingItems', 'fillingCalculations', 'workingShift', 'productionFillings.production')
                ->orderBy('id', 'desc')
                ->get();
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
    }

    /**
     * Get productions with remaining quantities for a specific formula
     */
    public function getProductionsWithRemaining(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Accept both product_assembly_id (frontend sends formula_id) and formula_id
            $formulaId = $request->product_assembly_id ?? $request->formula_id;
            
            $request->validate([
                'product_assembly_id' => 'required_without:formula_id|exists:formulations,id',
                'formula_id' => 'required_without:product_assembly_id|exists:formulations,id',
                'lab_reference_id' => 'nullable|exists:lab_references,id'
            ]);

            $query = Production::query()
                ->where('formula_id', $formulaId)
                ->where('remaining_quantity', '>', 0)
                ->whereIn('status', ['completed', 'partial']) // Only allow completed or partially used productions
                ->with([
                    'formulation' => function ($q) {
                        $q->select('id', 'formula_name');
                    }
                ]);

            // Filter by lab reference if provided
            if ($request->lab_reference_id) {
                $query->where('lab_reference_id', $request->lab_reference_id);
            }

            $productions = $query->orderBy('created_at', 'desc')->get();

            return $productions->map(function ($production) {
                return [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'remaining_quantity' => (float) $production->remaining_quantity,
                    'no_of_quantity' => (float) $production->no_of_quantity,
                    'created_at' => $production->created_at->toISOString(),
                    'formula_name' => $production->formulation->formula_name,
                    'color_code' => [
                        'id' => $production->lab_reference_id,
                        'name' => $production->lab_reference ?? 'N/A',
                        'code' => 'N/A'
                    ]
                ];
            });
        }, 'Productions with remaining quantities retrieved successfully.', 'Failed to retrieve productions with remaining quantities.');
    }

    /**
     * STEP 9: Calculate adjusted batch size with previous batch remaining
     * 
     * Always includes remaining quantity from previous batch automatically.
     * No radio button selection needed - it's automatic.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateAdjustedBatchSize(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $request->validate([
                'production_id' => 'required|exists:productions,id',
            ]);

            $production = Production::with(['formulation', 'previousBatch'])->find($request->production_id);

            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                ], 404);
            }

            $originalBatchSize = (float) ($production->batch_size ?? $production->no_of_quantity ?? 0);
            
            // Find previous batch with remaining quantity for same formula
            $previousBatch = Production::where('formula_id', $production->formula_id)
                ->where('id', '!=', $production->id)
                ->where('remaining_quantity', '>', 0)
                ->whereIn('status', ['completed', 'partial'])
                ->orderBy('created_at', 'desc')
                ->first();

            $previousBatchRemaining = $previousBatch ? (float) $previousBatch->remaining_quantity : 0;
            $adjustedBatchSize = $originalBatchSize + $previousBatchRemaining;

            // Update production with adjusted batch size
            $production->update([
                'adjusted_batch_size' => $adjustedBatchSize,
                'previous_batch_id' => $previousBatch?->id,
                'previous_batch_remaining_used' => $previousBatchRemaining,
            ]);

            Log::info("Adjusted batch size calculated", [
                'production_id' => $production->id,
                'original_batch_size' => $originalBatchSize,
                'previous_batch_id' => $previousBatch?->id,
                'previous_batch_remaining' => $previousBatchRemaining,
                'adjusted_batch_size' => $adjustedBatchSize,
            ]);

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'original_batch_size' => $originalBatchSize,
                'previous_batch' => $previousBatch ? [
                    'id' => $previousBatch->id,
                    'batch_number' => $previousBatch->batch_number,
                    'remaining_quantity' => $previousBatchRemaining,
                    'created_at' => $previousBatch->created_at->toISOString(),
                ] : null,
                'previous_batch_remaining' => $previousBatchRemaining,
                'adjusted_batch_size' => $adjustedBatchSize,
                'unit' => 'kg',
            ];
        }, 'Adjusted batch size calculated successfully.', 'Failed to calculate adjusted batch size.');
    }

    /**
     * STEP 10: Calculate filling details using adjusted batch size
     * 
     * Calculates number of drums/containers based on adjusted batch size.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateFillingDetails(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $request->validate([
                'production_id' => 'required|exists:productions,id',
                'filling_material_id' => 'required|exists:raw_products,id',
                'custom_batch_size' => 'nullable|numeric|min:0',
            ]);

            $production = Production::with('formulation')->find($request->production_id);
            $fillingMaterial = RawProduct::find($request->filling_material_id);

            if (!$production || !$fillingMaterial) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production or filling material not found',
                ], 404);
            }

            // Use custom batch size if provided, otherwise use adjusted batch size
            $adjustedBatchSize = $request->custom_batch_size 
                ?? $production->adjusted_batch_size 
                ?? $production->calculateAdjustedBatchSize();

            // Get drum/container capacity
            $drumCapacity = (float) ($fillingMaterial->capacity_value ?? 0);
            
            if ($drumCapacity <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Filling material does not have a valid capacity value',
                    'error' => 'Please set capacity_value for this filling material',
                ], 422);
            }

            // Calculate number of drums (round down to whole number)
            $calculatedDrums = floor($adjustedBatchSize / $drumCapacity);
            
            // Calculate remaining quantity that doesn't fill a complete drum
            $remainingQuantity = $adjustedBatchSize - ($calculatedDrums * $drumCapacity);

            // Get unit price for cost calculation
            $unitPrice = getValuatedUnitPrice($fillingMaterial->id, 'opening_price') ?? 0;
            $totalDrumCost = $unitPrice * $calculatedDrums;

            // Calculate formula cost per kg (for produced goods value)
            $formulaCostPerKg = 0;
            if ($production->formulationVersion) {
                $totalFormulaCost = 0;
                foreach ($production->formulationVersion->ingredients as $ingredient) {
                    $rawProductCost = $ingredient->rawProduct->cost ?? 0;
                    $totalFormulaCost += ($rawProductCost * $ingredient->quantity);
                }
                $formulaCostPerKg = $production->batch_size > 0 
                    ? $totalFormulaCost / $production->batch_size 
                    : 0;
            }

            // Total filling cost = (drum_price × drums) + (formula_cost_per_kg × batch_size)
            $formulaCostTotal = $formulaCostPerKg * $adjustedBatchSize;
            $totalFillingCost = $totalDrumCost + $formulaCostTotal;

            Log::info("Filling details calculated", [
                'production_id' => $production->id,
                'adjusted_batch_size' => $adjustedBatchSize,
                'drum_capacity' => $drumCapacity,
                'calculated_drums' => $calculatedDrums,
                'remaining_quantity' => $remainingQuantity,
                'drum_unit_price' => $unitPrice,
                'total_drum_cost' => $totalDrumCost,
                'formula_cost_per_kg' => $formulaCostPerKg,
                'total_filling_cost' => $totalFillingCost,
            ]);

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'original_batch_size' => (float) ($production->batch_size ?? $production->no_of_quantity),
                'adjusted_batch_size' => $adjustedBatchSize,
                'filling_material' => [
                    'id' => $fillingMaterial->id,
                    'name' => $fillingMaterial->title,
                    'capacity_value' => $drumCapacity,
                    'capacity_unit' => $fillingMaterial->capacity_unit ?? 'kg',
                    'full_capacity_label' => $fillingMaterial->full_capacity_label,
                    'unit_price' => $unitPrice,
                ],
                'drum_capacity' => $drumCapacity,
                'calculated_drums' => (int) $calculatedDrums,
                'remaining_quantity' => round($remainingQuantity, 4),
                'unit' => 'kg',
                'cost_breakdown' => [
                    'drum_unit_price' => round($unitPrice, 2),
                    'total_drum_cost' => round($totalDrumCost, 2),
                    'formula_cost_per_kg' => round($formulaCostPerKg, 2),
                    'formula_cost_total' => round($formulaCostTotal, 2),
                    'total_filling_cost' => round($totalFillingCost, 2),
                ],
            ];
        }, 'Filling details calculated successfully.', 'Failed to calculate filling details.');
    }

    /**
     * STEP 11 & 12: Get filling materials with capacity information
     * 
     * Returns filling materials with capacity values for dropdown selection.
     * Includes capacity_value, capacity_unit, price, and available stock.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFillingMaterials(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $query = RawProduct::query()
                ->whereIn('product_type', ['filling-material', 'packing-material'])
                ->where('is_active', true)
                ->with(['unit', 'rawProductCategory']);

            // Optional: filter by category
            if ($request->category_id) {
                $query->where('raw_product_category_id', $request->category_id);
            }

            // Optional: filter by capacity range
            if ($request->min_capacity) {
                $query->where('capacity_value', '>=', $request->min_capacity);
            }
            if ($request->max_capacity) {
                $query->where('capacity_value', '<=', $request->max_capacity);
            }

            $materials = $query->orderBy('title')->get();

            // Format for Select2 dropdown
            $results = $materials->map(function ($material) {
                $capacityLabel = $material->full_capacity_label ?? 'N/A';
                $unitPrice = getValuatedUnitPrice($material->id, 'opening_price') ?? 0;
                
                // Get available stock
                $availableStock = ProductStock::where('raw_product_id', $material->id)
                    ->where('stock_type', 'raw_product')
                    ->sum('quantity');

                // Format text for Select2: "3.7L Drum (10kg capacity) - 50 AED"
                $priceFormatted = number_format($unitPrice, 2);
                $text = "{$material->title}";
                if ($capacityLabel) {
                    $text .= " ({$capacityLabel} capacity)";
                }
                $text .= " - {$priceFormatted} AED";

                return [
                    'id' => $material->id,
                    'text' => $text,
                    'name' => $material->title,
                    'item_code' => $material->item_code,
                    'capacity_value' => (float) ($material->capacity_value ?? 0),
                    'capacity_unit' => $material->capacity_unit ?? 'kg',
                    'full_capacity_label' => $capacityLabel,
                    'price' => round($unitPrice, 2),
                    'retail_price' => (float) ($material->retail_price ?? 0),
                    'available_stock' => (float) $availableStock,
                    'unit' => $material->unit ? $material->unit->short_name : 'PCS',
                    'category' => $material->rawProductCategory ? $material->rawProductCategory->name : null,
                    'product_type' => $material->product_type,
                ];
            });

            return [
                'results' => $results,
                'total' => $results->count(),
            ];
        }, 'Filling materials retrieved successfully.', 'Failed to retrieve filling materials.');
    }

    /**
     * Get filling material details by ID
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFillingMaterialDetails($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $material = RawProduct::with(['unit', 'rawProductCategory'])->find($id);

            if (!$material) {
                return response()->json([
                    'success' => false,
                    'message' => 'Filling material not found',
                ], 404);
            }

            $unitPrice = getValuatedUnitPrice($material->id, 'opening_price') ?? 0;
            $availableStock = ProductStock::where('raw_product_id', $material->id)
                ->where('stock_type', 'raw_product')
                ->sum('quantity');

            return [
                'id' => $material->id,
                'name' => $material->title,
                'item_code' => $material->item_code,
                'capacity_value' => (float) ($material->capacity_value ?? 0),
                'capacity_unit' => $material->capacity_unit ?? 'kg',
                'full_capacity_label' => $material->full_capacity_label,
                'price' => round($unitPrice, 2),
                'retail_price' => (float) ($material->retail_price ?? 0),
                'available_stock' => (float) $availableStock,
                'unit' => $material->unit ? $material->unit->short_name : 'PCS',
                'category' => $material->rawProductCategory ? $material->rawProductCategory->name : null,
                'product_type' => $material->product_type,
                'is_filling_material' => $material->isFillingMaterial(),
            ];
        }, 'Filling material details retrieved successfully.', 'Failed to retrieve filling material details.');
    }

    /**
     * STEP 29: Calculate Drum Filling Cost
     * 
     * Calculate unit price for filled drums: formula cost + drum cost
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateDrumCost(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'drum_material_id' => 'required|exists:raw_products,id',
            'drums_filled' => 'required|integer|min:1',
            'capacity_per_drum' => 'nullable|numeric|min:0',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $fillingCostService = new FillingCostService();
            
            $result = $fillingCostService->calculateDrumCost(
                $request->production_id,
                $request->drum_material_id,
                $request->drums_filled,
                $request->capacity_per_drum
            );

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 422);
            }

            return $result['data'];
        }, 'Drum cost calculated successfully.', 'Failed to calculate drum cost.');
    }

    /**
     * STEP 29 & 30: Get Production Cost Summary
     * 
     * Get complete cost breakdown for a production batch including:
     * - Formula/material costs
     * - Over-usage costs
     * - Filling/drum costs
     * 
     * @param int $productionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getProductionCostSummary($productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            $fillingCostService = new FillingCostService();
            
            $result = $fillingCostService->getProductionCostSummary($productionId);

            if (!$result['success']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 404);
            }

            return $result['data'];
        }, 'Production cost summary retrieved successfully.', 'Failed to retrieve production cost summary.');
    }

    /**
     * Calculate suggested retail price based on cost + markup percentage
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateSuggestedRetailPrice(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'filling_material_id' => 'required|exists:raw_products,id',
            'markup_percentage' => 'required|numeric|min:0|max:1000',
            'capacity_per_drum' => 'required|numeric|min:0'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $production = Production::with(['itemsConsumed.material'])->find($request->production_id);
            $fillingMaterial = RawProduct::find($request->filling_material_id);

            // Calculate formula cost per kg from all consumed items
            $formulaCostPerKg = 0;
            if ($production->itemsConsumed) {
                foreach ($production->itemsConsumed as $consumed) {
                    if ($consumed->material) {
                        $unitPrice = getValuatedUnitPrice($consumed->material->id, 'opening_price') ?? 0;
                        $itemCost = $unitPrice * $consumed->consumed_quantity;
                        $formulaCostPerKg += $itemCost;
                    }
                }

                // Get total produced quantity to calculate cost per kg
                $totalProducedQty = $production->no_of_quantity ?? $production->batch_size ?? 1;
                $formulaCostPerKg = $totalProducedQty > 0 ? $formulaCostPerKg / $totalProducedQty : $formulaCostPerKg;
            }

            // Calculate cost per drum (formula cost per kg × capacity)
            $capacityPerDrum = (float) $request->capacity_per_drum;
            $formulaCostPerDrum = $formulaCostPerKg * $capacityPerDrum;

            // Get packing material cost
            $packingMaterialCost = getValuatedUnitPrice($fillingMaterial->id, 'opening_price') ?? 0;

            // Total cost per drum
            $totalCostPerDrum = $formulaCostPerDrum + $packingMaterialCost;

            // Apply markup
            $markup_percentage = (float) $request->markup_percentage;
            $markupAmount = ($totalCostPerDrum * $markup_percentage) / 100;
            $suggestedRetailPrice = $totalCostPerDrum + $markupAmount;

            Log::info("Suggested retail price calculated", [
                'production_id' => $production->id,
                'formula_cost_per_kg' => $formulaCostPerKg,
                'capacity_per_drum' => $capacityPerDrum,
                'formula_cost_per_drum' => $formulaCostPerDrum,
                'packing_material_cost' => $packingMaterialCost,
                'total_cost_per_drum' => $totalCostPerDrum,
                'markup_percentage' => $markup_percentage,
                'markup_amount' => $markupAmount,
                'suggested_retail_price' => $suggestedRetailPrice
            ]);

            return [
                'formula_cost_per_kg' => round($formulaCostPerKg, 2),
                'capacity_per_drum' => $capacityPerDrum,
                'formula_cost_per_drum' => round($formulaCostPerDrum, 2),
                'packing_material_cost' => round($packingMaterialCost, 2),
                'total_cost_per_drum' => round($totalCostPerDrum, 2),
                'markup_percentage' => $markup_percentage,
                'markup_amount' => round($markupAmount, 2),
                'suggested_retail_price' => round($suggestedRetailPrice, 2)
            ];
        }, 'Suggested retail price calculated successfully.', 'Failed to calculate suggested retail price.');
    }
}
