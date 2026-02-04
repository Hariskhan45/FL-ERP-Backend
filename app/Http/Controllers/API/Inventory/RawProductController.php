<?php

namespace App\Http\Controllers\API\Inventory;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\API\Manufacturing\FillingController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\AccountTransaction;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\RawProductCategory;
use App\Models\Manufacturing\ProductAssemblyItem;
use App\Models\User;
use App\Models\Warehouse\ProductStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RawProductController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $rawProducts = RawProduct::query()->with(['unit', 
            'subUnit', 
            'thumbnail', 
            'debitNotes'
            ])->active();
            $fillingController = new FillingController();
            $latestPrices = $fillingController->latestRetailPrice();

            if (request()->product_type) {
                $rawProducts = $rawProducts->whereIn('product_type', explode(',', request()->product_type));
            }

            $rawProducts = $rawProducts->get();
            
            $rawProducts->map(function ($rawProduct) use ($latestPrices) {
                $rawProduct->latest_retail_price = $latestPrices[$rawProduct->id]['retail_price'] ?? 0;
                $rawProduct->latest_capacity = $latestPrices[$rawProduct->id]['capacity'] ?? 0;
                $rawProduct->valuated_unit_price = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                return $rawProduct;
            });

            return $rawProducts;
        }, 'Raw Product List', 'Raw Product List Failed');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {

        return $this->doDBTransaction(function () use ($request) {
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $imageId = uploadMedia($image, 'raw-products');
            } else {
                $imageId = null;
            }

            $rawProduct = RawProduct::query()->create([
                'item_code' => $this->generateRawProductCode($request->raw_product_category_id)->original['data'],
                'raw_product_category_id' => $request->raw_product_category_id,
                'title' => $request->title,
                'product_type' => $request->product_type,
                'unit_id' => $request->unit_id,
                'retail_price' => $request->retail_price,
                'sub_unit_id' => $request->sub_unit_id,
                'purchase_description' => $request->purchase_description,
                'value_per_unit' => $request->value_per_unit,
                'valuation_method' => $request->valuation_method,
                'min_stock_level' => $request->min_stock_level,
                'opening_stock' => $request->opening_stock,
                'opening_stock_unit_balance' => $request->opening_stock_unit_balance,
                'opening_stock_total_balance' => $request->opening_stock_total_balance,
                'sale_description' => $request->sale_description,
                'image_id' => $imageId,
                'is_active' => $request->is_active ?? true,
            ]);

            if ($request->opening_stock > 0) {
                ProductStock::query()->create([
                    'stock_type' => 'raw_product',
                    'raw_product_id' => $rawProduct->id,
                    'unit_id' => $rawProduct->unit_id,
                    'sub_unit_id' => $rawProduct->sub_unit_id,
                    'quantity' => $rawProduct->opening_stock,
                    'stock_status' => 'in_stock',
                ]);

                $account = AccountingConfiguration::query()
                    ->where('accounting_category', 'inventory')
                    ->where('name', 'raw_material_stock_accounting_id')
                    ->first();
                if (!$account) {
                    throw new \Exception('Please select an account for stock.');
                }

                $retainedEarningAccount = AccountingConfiguration::query()
                    ->where('accounting_category', 'general')
                    ->where('name', 'retained_earning_account_id')
                    ->first();
                if (!$retainedEarningAccount) {
                    throw new \Exception('Retained earning account not found.');
                }

                $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                $transactionNumber = generateTransactionNo();
                $this->doAccountTransaction(
                    $account->account_id,
                    $account->increase,
                    'Opening Balance - Raw Product',
                    $valuationPrice * $rawProduct->opening_stock,
                    'raw_product',
                    RawProduct::class,
                    $rawProduct->id,
                    $transactionNumber
                );

                $this->doAccountTransaction(
                    $retainedEarningAccount->account_id,
                    $retainedEarningAccount->increase,
                    'Opening Balance - Raw Product',
                    $valuationPrice * $rawProduct->opening_stock,
                    'raw_product',
                    RawProduct::class,
                    $rawProduct->id,
                    $transactionNumber
                );

            }
            return $rawProduct;
        }, 'Raw Product Created', 'Raw Product Creation Failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(RawProduct $rawProduct)
    {
        return $this->doDBTransaction(function () use ($rawProduct) {
            $product = RawProduct::with(['unit', 'subUnit', 'thumbnail', 'debitNotes'])->active()->find($rawProduct->id);
            $this->recordActivity($product, 'Product detail retrieved', EventTypeEnum::DETAIL_RETRIEVED->value);
            return $product;
        }, 'Raw Product Detail', 'Raw Product Detail Failed');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(RawProduct $rawProduct)
    {
        return $this->doDBTransaction(function () use ($rawProduct) {
            return RawProduct::with(['unit', 'subUnit', 'thumbnail', 'debitNotes'])->active()->find($rawProduct->id);
        }, 'Product edit form opened', 'Product edit form opening failed');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, RawProduct $rawProduct)
    {
        return $this->doDBTransaction(function () use ($request, $rawProduct) {
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $imageId = uploadMedia($image, 'raw-products');
            } else {
                $imageId = $rawProduct->image_id;
            }
            $opening_stock_total_balance = $request->opening_stock * $request->opening_stock_unit_balance;
            if ($rawProduct->opening_stock !== $request->opening_stock || $rawProduct->opening_stock_unit_balance !== $request->opening_stock_unit_balance) {
                $opening_stock = $request->opening_stock;
                $opening_stock_unit_balance = $request->opening_stock_unit_balance;
                $opening_stock_total_balance = $opening_stock * $opening_stock_unit_balance;
                $accountTransaction = AccountTransaction::query()
                    ->where('source', 'raw_product')
                    ->where('source_model_type', RawProduct::class)
                    ->where('source_id', $rawProduct->id)
                    ->where('type', 'debit')
                    ->where('description', 'Opening Balance')
                    ->first();
                if ($accountTransaction) {
                    $accountTransaction->update([
                        'amount' => $opening_stock_total_balance,
                    ]);
                }

                $stockDetail = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('raw_product_id', $rawProduct->id)
                    ->first();

                if ($stockDetail) {
                    $stockDetail->update([
                        'quantity' => $opening_stock,
                    ]);
                } else {
                    ProductStock::query()->create([
                        'stock_type' => 'raw_product',
                        'raw_product_id' => $rawProduct->id,
                        'unit_id' => $rawProduct->unit_id,
                        'sub_unit_id' => $rawProduct->sub_unit_id,
                        'opening_quantity' => $opening_stock,
                        'stock_status' => 'in_stock',
                    ]);
                }
            }

            $rawProduct->update([
                'raw_product_category_id' => $rawProduct->raw_product_category_id,
                'item_code' => $rawProduct->item_code,
                'title' => $request->title,
                'product_type' => $request->product_type,
                'unit_id' => $request->unit_id,
                'sub_unit_id' => $request->sub_unit_id,
                'retail_price' => $request->retail_price,
                'purchase_description' => $request->purchase_description,
                'value_per_unit' => $request->value_per_unit,
                'valuation_method' => $request->valuation_method,
                'min_stock_level' => $request->min_stock_level,
                'opening_stock' => $request->opening_stock,
                'opening_stock_unit_balance' => $request->opening_stock_unit_balance,
                'opening_stock_total_balance' => $opening_stock_total_balance,
                'sale_description' => $request->sale_description,
                'image_id' => $imageId,
                'is_active' => $request->is_active ?? true,
            ]);
            return $rawProduct;
        }, 'Raw Product Updated', 'Raw Product Update Failed');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            if ($request->ids) {
                foreach ($request->ids as $id) {
                    $rawProduct = RawProduct::query()->find($id);
                    if ($rawProduct->opening_stock > 0) {
                        $account = AccountingConfiguration::query()
                            ->where('accounting_category', 'inventory')
                            ->where('name', 'raw_material_stock_accounting_id')
                            ->first();
                        if (!$account) {
                            return $this->sendError('Please select an account for stock.', 500);
                        }
                        $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                        AccountTransaction::query()->create([
                            'transaction_code' => generateCode('account_transaction')['account_transaction'],
                            'account_id' => $account->account_id,
                            'type' => $account->decrease,
                            'description' => 'Raw Product Deleted',
                            'amount' => $valuationPrice * $rawProduct->opening_stock,
                            'source' => 'raw_product',
                            'source_model_type' => RawProduct::class,
                            'source_id' => $rawProduct->id,
                            'subject' => 'user',
                            'subject_model_type' => User::class,
                            'subject_id' => auth()->user()->id,
                        ]);
                    }

                    $rawProduct->delete();
                }
            }
        }, 'Raw Product Deleted', 'Raw Product Deletion Failed');
    }

    public function getProductForPrint(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $rawProducts = RawProduct::with(['unit', 'subUnit', 'thumbnail', 'debitNotes'])
                ->whereIn('id', $request->ids)
                ->active();

            if ($request->type === 'label') {
                $message = 'Product Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Product Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($rawProducts as $rawProduct) {
                $this->recordActivity($rawProduct, $message, $event);
            }

            return $rawProducts->get();
        }, 'Raw Product List', 'Raw Product List Failed');
    }

    public function trashItems(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $trashProducts = RawProduct::onlyTrashed()->with(['unit', 'subUnit', 'thumbnail', 'debitNotes'])->get();
            $fillingController = new FillingController();
            $latestPrices = $fillingController->latestRetailPrice();

            $trashProducts->map(function ($rawProduct) use ($latestPrices) {
                $rawProduct->latest_retail_price = $latestPrices[$rawProduct->id]['retail_price'] ?? 0;
                $rawProduct->latest_capacity = $latestPrices[$rawProduct->id]['capacity'] ?? 0;
                return $rawProduct;
            });
            return $trashProducts;
        }, 'Raw Product Trash Item list', 'Raw Product Trash Item list Failed');
    }

    public function restore(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            if ($request->ids) {
                foreach ($request->ids as $id) {
                    $rawProduct = RawProduct::onlyTrashed()->find($id);
                    $rawProduct->restore();
                    $account = AccountingConfiguration::query()
                        ->where('accounting_category', 'inventory')
                        ->where('name', 'raw_material_stock_accounting_id')
                        ->first();
                    if (!$account) {
                        return $this->sendError('Please select an account for stock.', 500);
                    }
                    $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                    $this->doAccountTransaction(
                        $account->account_id,
                        $account->increase,
                        'Opening Balance',
                        $valuationPrice * $rawProduct->opening_stock,
                        'raw_product',
                        RawProduct::class,
                        $rawProduct->id
                    );
                }
            }
        }, 'Raw Product Restored', 'Raw Product Restoration Failed');
    }

    public function storeRawProductCategory(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return RawProductCategory::query()->create([
                'name' => $request->name,
                'description' => $request->description,
                'code' => $request->code,
            ]);
        }, 'Raw Product Category Created', 'Raw Product Category Creation Failed');
    }

    public function updateRawProductCategory(Request $request, RawProductCategory $rawProductCategory)
    {
        return $this->doDBTransaction(function () use ($request, $rawProductCategory) {
            $rawProductCategory->update([
                'name' => $request->name,
                'description' => $request->description,
                'code' => $request->code,
            ]);
            return $rawProductCategory;
        }, 'Raw Product Category Updated', 'Raw Product Category Update Failed');
    }

    public function destroyRawProductCategory(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            if ($request->ids) {
                foreach ($request->ids as $id) {
                    $rawProductCategory = RawProductCategory::query()->find($id);
                    $rawProductCategory->delete();
                }
            }
        }, 'Raw Product Category Deleted', 'Raw Product Category Deletion Failed');
    }

    public function getRawProductCategories()
    {
        return $this->doDBTransaction(function () {
            return RawProductCategory::query()->get();
        }, 'Raw Product Category List', 'Raw Product Category List Failed');
    }

    public function generateRawProductCode($rawProductCategory)
    {
        return $this->doDBTransaction(function () use ($rawProductCategory) {
            $rawProductCategoryDetail = RawProductCategory::query()->find($rawProductCategory);
            $code = 'RM-';
            $baseCode = $rawProductCategoryDetail->code;
            
            // Find the next available number by checking existing codes
            $counter = 1;
            do {
                $formattedNumber = str_pad($counter, 4, '0', STR_PAD_LEFT);
                $generatedCode = $code . $baseCode . '-' . $formattedNumber;
                
                // Check if this code already exists (including soft deleted records)
                $exists = RawProduct::query()
                    ->where('item_code', $generatedCode)
                    ->withTrashed()
                    ->exists();
                
                if (!$exists) {
                    return $generatedCode;
                }
                
                $counter++;
            } while ($counter <= 9999); // Prevent infinite loop
            
            throw new \Exception('Unable to generate unique code. Maximum limit reached.');
        }, 'Raw Product Code Generated', 'Raw Product Code Generation Failed');
    }

    public function updateRawProduct(Request $request)
    {
        $unitPrice = $request->unit_price;
        $openingStock = $request->opening_stock;
        /* Will update following tables
         * 1. Raw Product
         * 2. Product Assembly Items
         * 3. Production Items
         * 5. Filling Items
         * 6. Account Transactions
         * */

        DB::beginTransaction();
        try {
            $rawProduct = RawProduct::query()->find($request->id);

            /* Raw Product Updates */
            if ($request->unit_price) {
                $rawProduct->update([
                    'opening_stock_unit_balance' => $request->unit_price,
                    'opening_stock_total_balance' => $unitPrice * $rawProduct->opening_stock,
                ]);
            } elseif ($request->opening_stock) {
                $rawProduct->update([
                    'opening_stock' => $request->opening_stock,
                    'opening_stock_total_balance' => $rawProduct->opening_stock_unit_balance * $request->opening_stock,
                ]);
            }

            /* Product Assembly Items Updates */
            $productAssemblyItems = ProductAssemblyItem::query()->where('raw_product_id', $rawProduct->id)->get();
            foreach ($productAssemblyItems as $productAssemblyItem) {
                $productAssemblyItem->update([
                    'cost' => $rawProduct->valuated_unit_price * $productAssemblyItem->quantity,
                    'total' => $rawProduct->valuated_unit_price * $productAssemblyItem->quantity,
                ]);
            }

            /* Production Items Updates */
            $productionItems = ProductAssemblyItem::query()->where('raw_product_id', $rawProduct->id)->get();
            foreach ($productionItems as $productionItem) {
                $productionItem->update([
                    'unit_cost' => $unitPrice,
                    'available_quantity' => $unitPrice,
                    'required_quantity' => $unitPrice,
                    'total_cost' => $unitPrice,
                ]);
            }

            /* Filling Items Updates */
            $rawProduct->fillingItems()->update([
                'unit_price' => $unitPrice,
            ]);

            /* Account Transaction Updates */
            $accountTransaction = AccountTransaction::query()
                ->where('source', 'raw_product')
                ->where('source_id', $rawProduct->id)
                ->where('description', 'Opening Balance')
                ->first();

            if ($accountTransaction) {
                $accountTransaction->update([
                    'amount' => $unitPrice * $openingStock,
                ]);
            }

            DB::commit();
            return $this->sendResponse($rawProduct, 'Raw Product Updated');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->sendError('Raw Product Update Failed. ' . $e->getMessage(), 500);
        }
    }

    public function getValuatedPriced(RawProduct $rawProduct)
    {
        return $this->doDBTransaction(function () use ($rawProduct) {
            $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
            $rawProduct = RawProduct::with([
                'unit',
                'subUnit',
            ])->find($rawProduct->id);
            return [
                'valuated_unit_price' => $valuationPrice,
                'raw_product' => $rawProduct
            ];
        }, 'Valuated Price Retrieved', 'Valuated Price Retrieval Failed');
    }

    public function purchaseHistory(RawProduct $rawProduct)
    {
        return $this->doDBTransaction(function () use ($rawProduct) {
            try {
                // Get purchase history from Local Purchase Orders
                $lpoHistory = \App\Models\Purchase\LocalPurchaseOrderItem::query()
                    ->with(['localPurchaseOrder.vendor', 'localPurchaseOrder.currency'])
                    ->where('raw_product_id', $rawProduct->id)
                    ->whereHas('localPurchaseOrder', function ($query) {
                        $query->whereIn('status', [
                            \App\Enums\StatusEnum::Completed->value,
                            \App\Enums\StatusEnum::Partial->value
                        ]);
                    })
                    ->get()
                    ->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'purchase_date' => $item->localPurchaseOrder->created_at->format('Y-m-d'),
                            'unit_price' => (float) $item->unit_price,
                            'quantity' => (float) $item->quantity,
                            'vendor_name' => $item->localPurchaseOrder->vendor->name ?? 'Unknown Vendor',
                            'lpo_number' => $item->localPurchaseOrder->po_number ?? 'N/A',
                            'created_at' => $item->localPurchaseOrder->created_at->toISOString(),
                            'total_amount' => (float) ($item->unit_price * $item->quantity),
                            'currency' => $item->localPurchaseOrder->currency->code ?? 'AED',
                            'source' => 'lpo'
                        ];
                    });

                // Get purchase history from Good Receive Notes (actual received items)
                $grnHistory = \App\Models\Purchase\GoodReceiveNoteItem::query()
                    ->with(['goodReceivedNote.vendor'])
                    ->where('raw_product_id', $rawProduct->id)
                    ->whereHas('goodReceivedNote', function ($query) {
                        $query->whereIn('status', [
                            \App\Enums\StatusEnum::Completed->value,
                            \App\Enums\StatusEnum::Partial->value
                        ]);
                    })
                    ->get()
                    ->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'purchase_date' => $item->goodReceivedNote->created_at->format('Y-m-d'),
                            'unit_price' => (float) $item->unit_price,
                            'quantity' => (float) $item->received_quantity,
                            'vendor_name' => $item->goodReceivedNote->vendor->name ?? 'Unknown Vendor',
                            'lpo_number' => $item->goodReceivedNote->grn_number ?? 'N/A',
                            'created_at' => $item->goodReceivedNote->created_at->toISOString(),
                            'total_amount' => (float) ($item->unit_price * $item->received_quantity),
                            'currency' => 'AED', // Default currency since GRN doesn't have currency field
                            'source' => 'grn'
                        ];
                    });

                // Combine and sort by date
                $purchaseHistory = $lpoHistory->concat($grnHistory)
                    ->sortByDesc('created_at')
                    ->take(20) // Limit to recent 20 purchases
                    ->values();

                // Calculate summary statistics
                $totalPurchases = $purchaseHistory->count();
                $averagePrice = $totalPurchases > 0 ? $purchaseHistory->avg('unit_price') : 0;
                $latestPrice = $totalPurchases > 0 ? $purchaseHistory->first()['unit_price'] : 0;
                $lowestPrice = $totalPurchases > 0 ? $purchaseHistory->min('unit_price') : 0;
                $highestPrice = $totalPurchases > 0 ? $purchaseHistory->max('unit_price') : 0;

                $summary = [
                    'total_purchases' => $totalPurchases,
                    'average_price' => round($averagePrice, 2),
                    'latest_price' => round($latestPrice, 2),
                    'lowest_price' => round($lowestPrice, 2),
                    'highest_price' => round($highestPrice, 2)
                ];

                return [
                    'data' => $purchaseHistory,
                    'summary' => $summary
                ];
            } catch (\Exception $e) {
                Log::error('Purchase history retrieval failed for product ID: ' . $rawProduct->id, [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                throw $e;
            }
        }, 'Purchase History Retrieved', 'Purchase History Retrieval Failed');
    }

    /**
     * Get packing materials only
     * Fetches materials where product_type is 'packing' or category name contains 'packing'/'packaging'
     */
    public function getPackingMaterials()
    {
        return $this->doDBTransaction(function () {
            $packingMaterials = RawProduct::query()
                ->with(['unit', 'subUnit', 'rawProductCategory'])
                ->where(function ($query) {
                    $query->where('product_type', 'packing')
                        ->orWhereHas('rawProductCategory', function ($q) {
                            $q->where('name', 'like', '%packing%')
                                ->orWhere('name', 'like', '%packaging%');
                        });
                })
                ->active()
                ->get()
                ->map(function ($material) {
                    // Get stock information
                    $stock = ProductStock::where('raw_product_id', $material->id)->first();
                    $availableStock = $stock ? $stock->quantity : 0;

                    // Get capacity information (retail_price is used as capacity for packing materials)
                    $capacity = $material->retail_price ?? 0;
                    $capacityUnit = $material->unit->name ?? 'kg';

                    // Get valuated unit price
                    $unitPrice = getValuatedUnitPrice($material->id, 'opening_price');

                    return [
                        'id' => $material->id,
                        'name' => $material->title,
                        'item_code' => $material->item_code,
                        'capacity' => (float) $capacity,
                        'capacity_unit' => $capacityUnit,
                        'available_stock' => (float) $availableStock,
                        'unit_price' => (float) $unitPrice,
                        'unit' => $material->unit,
                        'sub_unit' => $material->subUnit,
                        'category' => $material->rawProductCategory,
                        'product_type' => $material->product_type
                    ];
                });

            return $packingMaterials;
        }, 'Packing Materials Retrieved', 'Packing Materials Retrieval Failed');
    }
}
