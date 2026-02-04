<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Enums\EventTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionFilling;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use Illuminate\Http\Request;

class FillingControllerFinalBackup extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Filling::query()
                ->where('generation_type', 'manual')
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


//    public function store(Request $request)
//    {
//        return $this->doDBTransaction(function () use ($request) {
//            // Retrieve and validate the necessary accounts
//            $accounts = AccountingConfiguration::query()
//                ->whereIn('name', [
//                    'raw_material_stock_accounting_id',
//                    'produced_goods_account_id',
//                    'finish_goods_account_id',
//                    'wastage_account_id'
//                ])
//                ->get()
//                ->keyBy('name');
//
//            // Create the Filling record
//            $filling = Filling::query()->create([
//                'product_assembly_id' => $request->product_assembly_id,
//                'filling_code' => generateCode('filling')['filling'],
//                'filling_date' => $request->filling_date,
//                'filling_time' => $request->filling_time,
//                'filling_shift_id' => $request->filling_shift_id,
//                'has_wastage' => $request->has_wastage ?? 0,
//                'batch_usage_order' => $request->usage_order ?? 'first-in-first-out',
//                'is_active' => 1,
//            ]);
//
//            $batchCalculations = collect($request->batch_calculations);
//
//            // Sort the batch calculations based on the usage order
//            $batchCalculations = $filling->batch_usage_order === 'last-in-first-out'
//                ? $batchCalculations->sortByDesc('created_at')
//                : $batchCalculations->sortBy('created_at');
//
//            /* Batch Calculation */
//            $remainingRequiredQuantity = collect($request->filling_calculation)->sum('filling_quantity');
//            $fillingCalculationsGrouped = [];
//            $previousBatchRemaining = 0;
//            $usedQuantityArr = [];
//
//            foreach ($batchCalculations as $batch) {
//                $batchQuantity = $batch['quantity'] + $previousBatchRemaining;
//                $capacity = $request->filling_calculation[0]['capacity'];
//
//                while ($remainingRequiredQuantity > 0 && $batchQuantity >= $capacity) {
//                    $usedQuantity = min($batchQuantity, $capacity);
//                    $key = $batch['production_id'] . '-' . $batch['batch_number'];
//
//                    $fillingCalculationsGrouped[$key] = $fillingCalculationsGrouped[$key] ?? [
//                        'filling_id' => $filling->id,
//                        'product_assembly_id' => Production::find($batch['production_id'])->product_assembly_id,
//                        'production_id' => $batch['production_id'],
//                        'batch_number' => $batch['batch_number'],
//                        'raw_product_id' => $request->filling_calculation[0]['raw_product_id'],
//                        'unit_id' => $request->filling_calculation[0]['unit_id'],
//                        'unit_price' => $request->filling_calculation[0]['unit_price'],
//                        'retail_price' => $request->filling_calculation[0]['retail_price'],
//                        'capacity' => $capacity,
//                        'filling_quantity' => 0,
//                        'required_quantity' => 0,
//                        'total_cost' => 0,
//                        'has_segregation' => 0,
//                    ];
//
//                    $fillingCalculationsGrouped[$key]['filling_quantity'] += $usedQuantity;
//                    $fillingCalculationsGrouped[$key]['required_quantity'] += floor($usedQuantity / $capacity);
//                    $fillingCalculationsGrouped[$key]['total_cost'] += $request->filling_calculation[0]['unit_price'] * floor($usedQuantity / $capacity);
//                    $fillingCalculationsGrouped[$key]['has_segregation'] = $batchQuantity < $capacity;
//
//                    $remainingRequiredQuantity -= $usedQuantity;
//                    $batchQuantity -= $usedQuantity;
//                    $previousBatchRemaining = $batchQuantity;
//
//                    dd($fillingCalculationsGrouped);
//                }
//            }
//
//            dd($fillingCalculationsGrouped);
//            foreach ($fillingCalculationsGrouped as $calculation) {
//                $rawProductDetail = RawProduct::query()->find($calculation['raw_product_id']);
//
//                $this->doAccountTransaction(
//                    $accounts['raw_material_stock_accounting_id']->account_id,
//                    $accounts['raw_material_stock_accounting_id']->decrease,
//                    'Raw Product (Filling Product) of ' . $calculation['required_quantity'] . ' quantity used in filling code ' . $filling->filling_code,
//                    $rawProductDetail->opening_valuated_unit_price * $calculation['required_quantity'],
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//
//                $fillingItemDetail = $filling->fillingCalculations()->create($calculation);
//                $formulaItems = $fillingItemDetail->productAssembly()->first();
//                $production = Production::query()->find($calculation['production_id']);
//                $perKgCost = $formulaItems->productAssemblyItems->sum('total');
//
//                $totalCost = (($calculation['capacity'] * $perKgCost) + $rawProductDetail->valuated_unit_price) * $calculation['required_quantity'];
//
//                $usedQuantityArr[$production->id]['production_id'] = $production->id;
//                $usedQuantityArr[$production->id]['used_quantity'] = $calculation['filling_quantity'];
//                $usedQuantityArr[$production->id]['remaining'] = $production->no_of_quantity - $calculation['filling_quantity'];
//
//                if ($request->has_wastage) {
//                    $remainingQuantityCost = $perKgCost * ($production->no_of_quantity - $calculation['filling_quantity']);
//                    $totalCost -= $remainingQuantityCost;
//                }
//
//                $this->doAccountTransaction(
//                    $accounts['finish_goods_account_id']->account_id,
//                    $accounts['finish_goods_account_id']->increase,
//                    'Filling of material ' . $rawProductDetail->title . ' with capacity of ' . $calculation['capacity'] . ' has been filled',
//                    $totalCost,
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//
//                $this->updateProductionDetails(
//                    $filling,
//                    $production,
//                    $calculation['filling_quantity'],
//                    $usedQuantityArr[$production->id],
//                    $request,
//                    $accounts['wastage_account_id']
//                );
//            }
//
//            /* Filling Items */
//            $fillingItems = collect($request->filling_items);
//            $totalProductions = [];
//
//            $fillingItems->each(function ($item) use ($filling, &$totalProductions) {
//                $filling->fillingItems()->create([
//                    'product_assembly_id' => $item['product_assembly_id'],
//                    'production_id' => $item['production_id'],
//                    'batch_number' => $item['batch_number'],
//                    'raw_product_id' => $item['raw_product_id'],
//                    'unit_id' => $item['unit_id'],
//                    'quantity' => $item['quantity'],
//                    'unit_cost' => $item['unit_price'],
//                    'available_quantity' => $item['available_quantity'],
//                    'required_quantity' => $item['required_quantity'],
//                    'total_cost' => $item['sub_total'],
//                ]);
//
//                $totalProductions[$item['production_id']] = $totalProductions[$item['production_id']] ?? [
//                    'production_id' => $item['production_id'],
//                    'batch_number' => $item['batch_number'],
//                    'total_cost' => 0,
//                    'filling_id' => $filling->id
//                ];
//
//                $totalProductions[$item['production_id']]['total_cost'] += $item['sub_total'];
//            });
//
//            foreach ($totalProductions as $value) {
//                $production = Production::query()->find($value['production_id']);
//
//                ProductionFilling::query()->create([
//                    'filling_id' => $filling->id,
//                    'production_id' => $production->id,
//                    'product_assembly_id' => $request->product_assembly_id
//                ]);
//
//                $totalCost = $production->productionItems()->sum('total_cost');
//                $perKgCost = $totalCost / $production->no_of_quantity;
//                $usedQuantity = $usedQuantityArr[$production->id]['used_quantity'];
//
//                $totalUsedProducedGoods = $perKgCost * $usedQuantity;
//
//                $this->doAccountTransaction(
//                    $accounts['produced_goods_account_id']->account_id,
//                    $accounts['produced_goods_account_id']->decrease,
//                    'Production with batch ' . $value['batch_number'] . ' has been used in filling with code ' . $filling->filling_code,
//                    $totalUsedProducedGoods,
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//            }
//
//            return $filling;
//        }, 'Filling created successfully.', 'Filling creation failed.');
//    }
//
//    private function updateProductionDetails($filling, $production, $usedQuantity, $batchCalculation, $request, $wastageAccount)
//    {
//        // Fetch the latest production quantity details
//        $productionQuantityDetails = $production->productionQuantityDetails()->latest()->first();
//
//        // Calculate the total used quantity including the current batch
//        $totalUsedQuantity = $productionQuantityDetails
//            ? $productionQuantityDetails->used_quantity + $usedQuantity
//            : $usedQuantity;
//
//        // Ensure the used quantity does not exceed the total available quantity
//        $totalUsedQuantity = min($totalUsedQuantity, $production->no_of_quantity);
//
//        // Calculate the remaining quantity
//        $remainingQuantity = $production->no_of_quantity - $totalUsedQuantity;
//
//        // Store the updated production details
//        $quantityData = [
//            'production_id' => $batchCalculation['production_id'],
//            'total_quantity' => $production->no_of_quantity,
//            'remaining_quantity' => $remainingQuantity,
//            'used_quantity' => $totalUsedQuantity,
//            'status' => 'used'
//        ];
//
//        // Insert the production quantity details
//        $production->productionQuantityDetails()->create($quantityData);
//
//        // Update the production status based on the remaining quantity
//        if ($remainingQuantity == 0) {
//            $production->update(['status' => StatusEnum::Completed->value]);
//        } elseif ($remainingQuantity > 0 && $remainingQuantity < $production->no_of_quantity) {
//            if ($request->has_wastage) {
//                $this->handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount);
//            } else {
//                $production->update(['status' => StatusEnum::Partial->value]);
//            }
//        }
//    }
//
//    private function handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount)
//    {
//        $production->wastage()->create([
//            'production_id' => $batchCalculation['production_id'],
//            'product_assembly_id' => $request->product_assembly_id,
//            'no_of_quantity' => $batchCalculation['remaining'],
//            'batch_number' => $batchCalculation['batch_number'],
//        ]);
//
//        $productAssembly = ProductAssembly::query()->find($request->product_assembly_id);
//        $wastageCost = $batchCalculation['remaining'] * $productAssembly->productAssemblyItems->sum('total');
//
//        if ($wastageCost > 0) {
//            $this->doAccountTransaction(
//                $wastageAccount->account_id,
//                $wastageAccount->increase,
//                'Production with batch number ' . $production->batch_number . ' used in filling ' . $filling->filling_code . ' has wastage ',
//                $wastageCost,
//                'filling',
//                Filling::class,
//                $filling->id
//            );
//        }
//
//        $production->update(['status' => StatusEnum::Completed->value]);
//    }

    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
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

            // Create the Filling record
            $filling = Filling::query()->create([
                'product_assembly_id' => $request->product_assembly_id,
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

            $fillingCalculations = collect($request->filling_calculation);

//            $fillingCalculationArr = [];
//            foreach ($batchCalculations as $batchCalculation) {
//                $usedQuantity = $batchCalculation['used'];
//                foreach ($fillingCalculations as $fillingCalculation) {
//
//                    $requiredItemToFill = $fillingCalculation['required_quantity'];
//                    $fillingQuantity = $fillingCalculation['filling_quantity'];
//                    $mod = $usedQuantity % $fillingCalculation['capacity'];
//
//                    if($usedQuantity<$fillingCalculation['capacity']){
//                        break;
//                    }
//                    dd($usedQuantity, $requiredItemToFill, $fillingQuantity);
//
//                    $fillingCalculationArr[] = [
//                        'filling_id' => $filling->id,
//                        'product_assembly_id' => $request->product_assembly_id,
//                        'production_id' => $batchCalculation['production_id'],
//                        'batch_number' => $batchCalculation['batch_number'],
//                        'raw_product_id' => $fillingCalculation['raw_product_id'],
//                        'unit_id' => $fillingCalculation['unit_id'],
//                        'unit_price' => $fillingCalculation['unit_price'],
//                        'retail_price' => $fillingCalculation['retail_price'],
//                        'capacity' => $fillingCalculation['capacity'],
//                        'filling_quantity' => $fillingCalculation['filling_quantity'],
//                        'required_quantity' => $fillingCalculation['required_quantity'],
//                        'total_cost' => $fillingCalculation['unit_price'] * $fillingCalculation['required_quantity'],
//                        'has_segregation' => 0,
//                    ];
//                }
//            }

            $storingStrategy = [];
            foreach ($batchCalculations as $batchCalculation) {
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
            foreach ($fillingCalculationArr as $key=>$value) {

                if(contains($finalCalculations, 'mixed')) {
                    $finalCalculations['mixed']['filling_quantity'] += $value['filling_quantity'];
                }

//                $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
//
//                $this->doAccountTransaction(
//                    $accounts['raw_material_stock_accounting_id']->account_id,
//                    $accounts['raw_material_stock_accounting_id']->decrease,
//                    'Raw Product (Filling Product) of ' . $item['required_quantity'] . ' quantity used in filling code ' . $filling->filling_code,
//                    $rawProductDetail->opening_valuated_unit_price * $item['required_quantity'],
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//
//                $fillingItemDetail = $filling->fillingCalculations()->create($item);
//                $formulaItems = $fillingItemDetail->productAssembly()->first();
//                $production = Production::query()->find($item['production_id']);
//                $perKgCost = $formulaItems->productAssemblyItems->sum('total');
//
//                $totalCost = (($item['capacity'] * $perKgCost) + $rawProductDetail->valuated_unit_price) * $item['required_quantity'];
//
//                $usedQuantityArr[$production->id]['production_id'] = $production->id;
//                $usedQuantityArr[$production->id]['used_quantity'] = $item['filling_quantity'];
//                $usedQuantityArr[$production->id]['remaining'] = $production->no_of_quantity - $item['filling_quantity'];
//
//                if ($request->has_wastage) {
//                    $remainingQuantityCost = $perKgCost * ($production->no_of_quantity - $item['filling_quantity']);
//                    $totalCost -= $remainingQuantityCost;
//                }
//
//                $this->doAccountTransaction(
//                    $accounts['finish_goods_account_id']->account_id,
//                    $accounts['finish_goods_account_id']->increase,
//                    'Filling of material ' . $rawProductDetail->title . ' with capacity of ' . $item['capacity'] . ' has been filled',
//                    $totalCost,
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//
//                $this->updateProductionDetails(
//                    $filling,
//                    $production,
//                    $item['filling_quantity'],
//                    $usedQuantityArr[$production->id],
//                    $request,
//                    $accounts['wastage_account_id']
//                );
            }
            dd($fillingCalculationArr);

            /* Filling Items */
            $fillingItems = collect($request->filling_items);
            $totalProductions = [];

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

                $totalProductions[$item['production_id']] = $totalProductions[$item['production_id']] ?? [
                    'production_id' => $item['production_id'],
                    'batch_number' => $item['batch_number'],
                    'total_cost' => 0,
                    'filling_id' => $filling->id
                ];

                $totalProductions[$item['production_id']]['total_cost'] += $item['sub_total'];
            });

//            foreach ($totalProductions as $value) {
//                $production = Production::query()->find($value['production_id']);
//
//                ProductionFilling::query()->create([
//                    'filling_id' => $filling->id,
//                    'production_id' => $production->id,
//                    'product_assembly_id' => $request->product_assembly_id
//                ]);
//
//                $totalCost = $production->productionItems()->sum('total_cost');
//                $perKgCost = $totalCost / $production->no_of_quantity;
//                $usedQuantity = $usedQuantityArr[$production->id]['used_quantity'];
//
//                $totalUsedProducedGoods = $perKgCost * $usedQuantity;
//
//                $this->doAccountTransaction(
//                    $accounts['produced_goods_account_id']->account_id,
//                    $accounts['produced_goods_account_id']->decrease,
//                    'Production with batch ' . $value['batch_number'] . ' has been used in filling with code ' . $filling->filling_code,
//                    $totalUsedProducedGoods,
//                    'filling',
//                    Filling::class,
//                    $filling->id
//                );
//            }

            // Store the raw product usage tracking array if needed for future tracking
            // e.g., RawProductUsage::insert($rawProductUsage);

            return $filling;
        }, 'Filling created successfully.', 'Filling creation failed.');
    }

    private function updateProductionDetails($filling, $production, $usedQuantity, $batchCalculation, $request, $wastageAccount)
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

        // Store the updated production details
        $quantityData = [
            'production_id' => $batchCalculation['production_id'],
            'total_quantity' => $production->no_of_quantity,
            'remaining_quantity' => $remainingQuantity,
            'used_quantity' => $totalUsedQuantity,
            'status' => 'used'
        ];

        // Insert the production quantity details
        $production->productionQuantityDetails()->create($quantityData);

        // Update the production status based on the remaining quantity
        if ($remainingQuantity == 0) {
            $production->update(['status' => StatusEnum::Completed->value]);
        } elseif ($remainingQuantity > 0 && $remainingQuantity < $production->no_of_quantity) {
            if ($request->has_wastage) {
                $this->handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount);
            } else {
                $production->update(['status' => StatusEnum::Partial->value]);
            }
        }
    }

    private function divideNumber($number, $divisor)
    {
        // Calculate the quotient and remainder
        $quotient = intdiv($number, $divisor);
        $remainder = $number % $divisor;

        // Initialize an array with `quotient` number of parts each of value `divisor`
        $partsArray = array_fill(0, $quotient, $divisor);

        // If there's a remainder, add it as the last part
        if ($remainder > 0) {
            $partsArray[] = $remainder;
        }

        return $partsArray;
    }

    private function handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount)
    {
        $production->wastage()->create([
            'production_id' => $batchCalculation['production_id'],
            'product_assembly_id' => $request->product_assembly_id,
            'no_of_quantity' => $batchCalculation['remaining'],
            'batch_number' => $batchCalculation['batch_number'],
        ]);

        $productAssembly = ProductAssembly::query()->find($request->product_assembly_id);
        $wastageCost = $batchCalculation['remaining'] * $productAssembly->productAssemblyItems->sum('total');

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
                ->with('fillingCalculations.productAssembly.productAssemblyItems', 'fillingItems.production', 'productionFillings')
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

    public function byProductAssembly(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            $production = Production::query()->where('product_assembly_id', $productAssembly->id)->get();
            $fillingCalculations = FillingCalculation::query()
                ->with('product', 'filling', 'productAssembly')
                ->where('product_assembly_id', $productAssembly->id)
                ->get();

            $remainingQuantities = [];

            foreach ($fillingCalculations as $filling) {
                $batchNumber = $filling->batch_number;
                $deliveredQuantities = DeliveryNoteItem::query()->where('batch_number', $batchNumber)
                    ->sum('delivered_quantity');

                $finalStock = $filling->required_quantity - $deliveredQuantities;

                if ($finalStock > 0) {
                    if (!isset($remainingQuantities[$batchNumber])) {
                        $remainingQuantities[$batchNumber] = [
                            'batch_number' => $batchNumber,
                            'items' => []
                        ];
                    }

                    $filling->final_stock = $finalStock;
                    $remainingQuantities[$batchNumber]['items'][] = $filling;
                }
            }
            return $remainingQuantities;
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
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
                ->where('product_assembly_id', $request->product_assembly_id)
                ->with('production', 'fillingItems', 'fillingCalculations', 'workingShift')
                ->get();
        }, 'Fillings retrieved successfully.', 'Fillings retrieval failed.');
    }
}
