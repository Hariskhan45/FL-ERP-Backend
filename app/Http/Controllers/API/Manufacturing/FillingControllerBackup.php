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

class FillingControllerBackup extends BaseAPIController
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


    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for stock.');
            }

            $productionAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'manufacturing')
                ->where('name', 'produced_goods_account_id')
                ->first();
            if (!$productionAccount) {
                throw new \Exception('Please select an account for produced goods.');
            }

            $fillingAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'manufacturing')
                ->where('name', 'finish_goods_account_id')
                ->first();
            if (!$fillingAccount) {
                throw new \Exception('Please select an account for finished goods.');
            }

            $wastageAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'manufacturing')
                ->where('name', 'wastage_account_id')
                ->first();
            if (!$wastageAccount) {
                throw new \Exception('Please select an account for wastage.');
            }

            $filling = new Filling([
                'product_assembly_id' => $request->product_assembly_id,
                'filling_code' => generateCode('filling')['filling'],
                'filling_date' => $request->filling_date,
                'filling_time' => $request->filling_time,
                'filling_shift_id' => $request->filling_shift_id,
                'has_wastage' => $request->has_wastage ?? 0,
                'batch_usage_order' => $request->usage_order ?? 'first-in-first-out',
                'is_active' => 1
            ]);
            $filling->save();

            $productionIds = explode(',', $request->production_ids);
            $batchUsageOrder = $request->usage_order;
            $batchCalculations = collect($request->batch_calculations);

            // Sorting the batch calculations based on the usage order
            if ($batchUsageOrder == 'last-in-first-out') {
                $batchCalculations = $batchCalculations->sortByDesc('created_at');
            } else {
                $batchCalculations = $batchCalculations->sortBy('created_at');
            }

            // Track the remaining quantities in each production batch
            $remainingQuantities = [];
            foreach ($batchCalculations as $batchCalculation) {
                $remainingQuantities[$batchCalculation['production_id']] = $batchCalculation['remaining'];
            }
            foreach ($batchCalculations as $batchCalculation) {
                $production = Production::query()->find($batchCalculation['production_id']);
                $usedQuantity = $batchCalculation['used'];
                $this->updateProductionDetails($filling, $production, $usedQuantity, $batchCalculation, $request, $wastageAccount);
            }

            foreach ($productionIds as $productionId) {
                ProductionFilling::query()->create([
                    'filling_id' => $filling->id,
                    'production_id' => $productionId,
                    'product_assembly_id' => $request->product_assembly_id
                ]);
            }

            // Processing the filling calculations
            $fillingCalculations = collect($request->filling_calculation);
            $fillingItems = collect($request->filling_items);

            $totalProductions = [];
            $fillingItems->each(function ($item) use ($filling, &$totalProductions) { // Pass by reference to modify the array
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

                // Check if the production_id already exists in the totalProduction array
                if (isset($totalProductions[$item['production_id']])) {
                    // Add the sub_total to the existing total cost
                    $totalProductions[$item['production_id']]['total_cost'] += $item['sub_total'];
                } else {
                    // Initialize the total cost for this production_id
                    $totalProductions[$item['production_id']] = [
                        'batch_number' => $item['batch_number'],
                        'total_cost' => $item['sub_total'],
                        'filling_id' => $filling->id
                    ];
                }
            });

            foreach ($totalProductions as $key => $value) {
                $this->doAccountTransaction(
                    $productionAccount->account_id,
                    $productionAccount->decrease,
                    'Production with batch ' . $value['batch_number'] . ' has been used in filling with code ' . $filling->filling_code,
                    $value['total_cost'],
                    'filling',
                    Filling::class,
                    $filling->id
                );
            }

            $updatedFillingCalculations = [];
            $transfers = [];
            $totalUsed = 0;
            $fillingQuantity = array_sum(array_column((array)$fillingCalculations, 'filling_quantity'));

            foreach ($fillingCalculations as $calculation) {
                $capacity = $calculation['capacity'];
                $remainingRequiredQuantity = $calculation['filling_quantity'];

                foreach ($batchCalculations as $batchIndex => &$batchCalculation) {
                    if ($remainingRequiredQuantity <= 0) {
                        break;
                    }

                    $batchQuantity = $batchCalculation['quantity'];
                    $availableQuantityInBatch = min($batchQuantity, $remainingRequiredQuantity);
                    $noOfItemFilled = floor($availableQuantityInBatch / $capacity);
                    $remainingInBatch = $availableQuantityInBatch % $capacity;

                    if ($availableQuantityInBatch > 0) {
                        $updatedFillingCalculations[] = [
                            'filling_id' => $filling->id,
                            'required_quantity' => $noOfItemFilled,
                            'filling_quantity' => $availableQuantityInBatch - $remainingInBatch,
                            'total_cost' => $noOfItemFilled * $calculation['unit_price'],
                            'production_id' => $batchCalculation['production_id'],
                            'batch_number' => $batchCalculation['batch_number'],
                            'has_segregation' => $remainingInBatch > 0 ? 1 : 0
                        ];

                        $remainingRequiredQuantity -= $availableQuantityInBatch;
                        $batchCalculation['quantity'] -= $availableQuantityInBatch;
                        $batchCalculation['remaining'] += $availableQuantityInBatch;
                    }

                    if ($remainingInBatch > 0) {
                        // Handle the remaining quantity that didn't fill a complete unit
//                        dd($calculation);
                        if ($batchCalculation['production_id'] !== $calculation['product_assembly_id']) {
                            $transfers[] = [
                                'from_production_id' => $batchCalculation['production_id'],
                                'to_production_id' => $calculation['product_assembly_id'], // Or any other logic for determining this ID
                                'quantity' => $remainingInBatch
                            ];
                        }
                    }
                }
            }

            // Persist updated filling calculations and transfers as needed
            dd($updatedFillingCalculations, $transfers);

            foreach ($updatedFillingCalculations as $updatedFillingCalculation) {
                $rawProductDetail = RawProduct::query()->find($updatedFillingCalculation['raw_product_id']);

                $this->doAccountTransaction(
                    $rawMaterialAccount->account_id,
                    $rawMaterialAccount->decrease,
                    'Raw Product (Filling Product) of ' . $updatedFillingCalculation['required_quantity'] . ' quantity used in filling code ' . $filling->filling_code,
                    $rawProductDetail->opening_valuated_unit_price * $updatedFillingCalculation['required_quantity'],
                    'filling',
                    Filling::class,
                    $filling->id
                );

                $fillingItemDetail = $filling->fillingCalculations()->create($updatedFillingCalculation);
                $formulaItems = $fillingItemDetail->productAssembly()->first();
                $perKgCost = 0;
                foreach ($formulaItems->productAssemblyItems as $formulaItem) {
                    $perKgCost += $formulaItem->total;
                }

                $totalCost = (($updatedFillingCalculation['capacity'] * $perKgCost) + $rawProductDetail->valuated_unit_price) * $updatedFillingCalculation['required_quantity'];

                $this->doAccountTransaction(
                    $fillingAccount->account_id,
                    $fillingAccount->increase,
                    'Filling of material  ' . $rawProductDetail->title . ' with capacity of  ' . $updatedFillingCalculation['capacity'] . ' has been filled',
                    $totalCost,
                    'filling',
                    Filling::class,
                    $filling->id
                );
            }

            // Log the transfers for tracking
            foreach ($transfers as $transfer) {
                $this->logTransfer($transfer['from_production_id'], $transfer['to_production_id'], $transfer['quantity']);
            }

            return $filling;
        }, 'Filling created successfully.', 'Filling creation failed.');
    }

    private function updateProductionDetails($filling, $production, $usedQuantity, $batchCalculation, $request, $wastageAccount)
    {
        // Fetch the latest production quantity details
        $productionQuantityDetails = $production->productionQuantityDetails()->latest()->first();
//        dd($productionQuantityDetails);
        // Calculate the total used quantity including the current batch
        $totalUsedQuantity = $productionQuantityDetails ? $productionQuantityDetails->used_quantity + $usedQuantity : $usedQuantity;
//        $totalUsedQuantity = $usedQuantity;

        // Ensure the used quantity does not exceed the total available quantity
        if ($totalUsedQuantity > $production->no_of_quantity) {
            $totalUsedQuantity = $production->no_of_quantity;
        }

        // Calculate the remaining quantity
        $remainingQuantity = $production->no_of_quantity - $totalUsedQuantity;

        // Store the updated production details
        $quantityData = [
            'production_id' => $batchCalculation['production_id'],
            'total_quantity' => $production->no_of_quantity,
            'remaining_quantity' => $remainingQuantity,
            'used_quantity' => $totalUsedQuantity,
//            'status' => $remainingQuantity == 0 ? 'completed' : 'used'
            'status' => 'used'
        ];

//        dd($quantityData);
        // Insert the production quantity details
        $production->productionQuantityDetails()->create($quantityData);

        // Update the production status based on the remaining quantity
        if ($remainingQuantity == 0) {
            $production->update(['status' => StatusEnum::Completed->value]);
        } elseif ($remainingQuantity > 0 && $remainingQuantity < $production->no_of_quantity) {
            if (isset($request->has_wastage) && $request->has_wastage == 1) {
                $this->handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount);
            } else {
                $production->update(['status' => StatusEnum::Partial->value]);
            }
        }
//        return $quantityData;
    }

    private function handleWastage($filling, $production, $batchCalculation, $request, $wastageAccount)
    {
        $wastageCreated = $production->wastage()->create([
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
