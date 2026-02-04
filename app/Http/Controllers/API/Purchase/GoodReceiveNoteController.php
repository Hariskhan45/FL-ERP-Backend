<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Enums\GenerationTypeEnum;
use App\Enums\PurchaseTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\LocalPurchaseOrder;
use App\Models\Purchase\LocalPurchaseOrderItem;
use App\Models\Purchase\PurchaseRequisition;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBillItem;
use App\Models\Warehouse\ProductStock;
use App\Models\Inventory\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GoodReceiveNoteController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $goodReceiveNotes = GoodReceiveNote::query()->with(['user', 'vendor', 'linkedLocalPurchaseOrders', 'convertedVendorBill'])->get();
            foreach ($goodReceiveNotes as $goodReceiveNote) {
                // Load related local purchase orders if needed
                if ($goodReceiveNote->local_purchase_order_ids) {
                    $lpoIds = explode(',', $goodReceiveNote->local_purchase_order_ids);
                    $goodReceiveNote->load(['linkedLocalPurchaseOrders' => function($query) use ($lpoIds) {
                        $query->whereIn('local_purchase_order_id', $lpoIds);
                    }]);
                }
                
                // Load related purchase requisitions if needed
                if ($goodReceiveNote->purchase_requisition_ids) {
                    $prIds = explode(',', $goodReceiveNote->purchase_requisition_ids);
                    $goodReceiveNote->setAttribute('purchase_requisitions', 
                        PurchaseRequisition::query()->whereIn('id', $prIds)->get()
                    );
                }
            }
            return $goodReceiveNotes;
        }, 'Good Receive Notes retrieved successfully.', 'Good Receive Notes retrieval failed.');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Update Local Purchase Order status based on received quantities
     */
    private function updateLpoStatus($lpoId)
    {
        Log::info("Starting LPO status update for LPO ID: {$lpoId}");
        
        $lpo = LocalPurchaseOrder::find($lpoId);
        if (!$lpo) {
            Log::warning("LPO not found with ID: {$lpoId}");
            return;
        }

        Log::info("Current LPO status: {$lpo->status}");

        // Get all items for this LPO
        $lpoItems = LocalPurchaseOrderItem::where('local_purchase_order_id', $lpoId)->get();
        
        if ($lpoItems->isEmpty()) {
            Log::warning("No LPO items found for LPO ID: {$lpoId}");
            return;
        }

        Log::info("Found {$lpoItems->count()} items for LPO ID: {$lpoId}");

        $totalItems = $lpoItems->count();
        $completedItems = 0;
        $partialItems = 0;
        $pendingItems = 0;

        foreach ($lpoItems as $item) {
            Log::info("Item ID: {$item->id}, Quantity: {$item->quantity}, Received: {$item->received_quantity}");
            
            if ($item->received_quantity >= $item->quantity) {
                $completedItems++;
            } elseif ($item->received_quantity > 0) {
                $partialItems++;
            } else {
                $pendingItems++;
            }
        }

        Log::info("Status counts - Completed: {$completedItems}, Partial: {$partialItems}, Pending: {$pendingItems}");

        // Determine LPO status based on item statuses
        if ($completedItems === $totalItems) {
            // All items fully received
            $newStatus = StatusEnum::Completed->value;
        } elseif ($partialItems > 0 || $completedItems > 0) {
            // Some items partially or fully received
            $newStatus = StatusEnum::Partial->value;
        } else {
            // No items received yet
            $newStatus = StatusEnum::Pending->value;
        }

        // Determine if all items are received
        $allItemsReceived = ($completedItems === $totalItems);

        Log::info("Calculated new status: {$newStatus}, All items received: " . ($allItemsReceived ? 'true' : 'false'));

        // Update LPO status and all_items_received field if needed
        $updateData = [];
        if ($lpo->status !== $newStatus) {
            $updateData['status'] = $newStatus;
        }
        if ($lpo->all_items_received !== $allItemsReceived) {
            $updateData['all_items_received'] = $allItemsReceived;
        }

        if (!empty($updateData)) {
            $lpo->update($updateData);
            $this->recordActivity($lpo, "Purchase Order updated - Status: {$newStatus}, All items received: " . ($allItemsReceived ? 'Yes' : 'No'), EventTypeEnum::UPDATED->value);
            Log::info("LPO updated - Status: {$newStatus}, All items received: " . ($allItemsReceived ? 'true' : 'false'));
        } else {
            Log::info("LPO unchanged - Status: {$newStatus}, All items received: " . ($allItemsReceived ? 'true' : 'false'));
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Validate that LPOs haven't been converted to GRN already
            if ($request->local_purchase_order_ids) {
                $lpoIds = explode(',', $request->local_purchase_order_ids);
                $convertedLpos = LocalPurchaseOrder::whereIn('id', $lpoIds)
                    ->whereNotNull('converted_grn_id')
                    ->pluck('po_number', 'converted_grn_id')
                    ->toArray();
                
                if (!empty($convertedLpos)) {
                    $lpoNumbers = implode(', ', array_keys($convertedLpos));
                    $grnIds = implode(', ', array_values($convertedLpos));
                    throw new \Exception("LPO(s) {$lpoNumbers} have already been converted to GRN(s) #{$grnIds}");
                }
            }

            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for stock.');
            }

            $unBilledPayableAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'un_billed_payable_account_id')
                ->first();
            if (!$unBilledPayableAccount) {
                throw new \Exception('Please select an account for un billed payable.');
            }

            $goodReceiveNote = GoodReceiveNote::query()->create([
                'grn_number' => generateCode('good_receive_note')['good_receive_note'],
                'vendor_id' => $request->vendor_id,
                'status' => StatusEnum::Pending->value,
                'type' => PurchaseTypeEnum::MATERIAL->value,
                'generation_type' => GenerationTypeEnum::MANUAL->value,
                'description' => $request->description,
            ]);

            $localPurchaseOrders = explode(',', $request->local_purchase_order_ids);
            $goodReceiveNote->linkedLocalPurchaseOrders()->createMany(array_map(function ($localPurchaseOrder) {
                return ['local_purchase_order_id' => $localPurchaseOrder];
            }, $localPurchaseOrders));

            $items = $request->items;
            $totalAmountOfGRN = 0;
            $updatedLpoIds = []; // Track which LPOs need status updates

            foreach ($items as $item) {
                $lpoItemDetails = LocalPurchaseOrderItem::query()->where('local_purchase_order_id', $item['local_purchase_order_id'])
                    ->where('raw_product_id', $item['raw_product_id']);
                
                if ($item['purchase_requisition_id']) {
                    $lpoItemDetails->where('purchase_requisition_id', $item['purchase_requisition_id']);
                } else {
                    $lpoItemDetails->whereNull('purchase_requisition_id');
                }
                
                $lpoItemDetails = $lpoItemDetails->first();

                // Update LPO item with received quantity and status
                $newReceivedQuantity = $lpoItemDetails->received_quantity + $item['received_quantity'];
                
                if ($newReceivedQuantity < $item['quantity']) {
                    $status = StatusEnum::Partial->value;
                } else {
                    $status = StatusEnum::Completed->value;
                }
                
                $lpoItemDetails->update([
                    'status' => $status,
                    'received_quantity' => $newReceivedQuantity
                ]);

                // Track LPO IDs that need status updates
                if (!in_array($item['local_purchase_order_id'], $updatedLpoIds)) {
                    $updatedLpoIds[] = $item['local_purchase_order_id'];
                }

                if ($item['received_quantity'] > 0) {

//                    $productDetail = RawProduct::query()->find($item['raw_product_id']);
                    $beforeTaxTotal = $item['received_quantity'] * $item['unit_price'];
                    $discountAmount = 0;

                    if (isset($item['discount_type'])) {
                        if ($item['discount_type'] == 'percentage') {
                            $discountAmount = ($beforeTaxTotal * $item['discount_amount_rate']) / 100;
                        } else {
                            $discountAmount = $item['discount_amount_rate'];
                        }
                    }

                    $afterDiscountTotal = $beforeTaxTotal - $discountAmount;
                    $taxAmount = $item['tax_amount'];
                    $grandTotal = $afterDiscountTotal + $taxAmount;

                    $goodReceiveNoteItem = $goodReceiveNote->rawProducts()->create([
                        'local_purchase_order_id' => $item['local_purchase_order_id'],
                        'purchase_requisition_id' => $item['purchase_requisition_id'],
                        'raw_product_id' => $item['raw_product_id'],
                        'quantity' => $item['quantity'],
                        'received_quantity' => $item['received_quantity'],
                        'unit_id' => $item['unit_id'],
                        'unit_price' => $item['unit_price'],
                        'total_price' => $beforeTaxTotal,
                        'description' => $item['description'],
                        'discount_type' => isset($item['discount_type']) ? $item['discount_type'] : null,
                        'discount_amount_rate' => isset($item['discount_amount_rate']) ? $item['discount_amount_rate'] : 0,
                        'sub_total' => $afterDiscountTotal,
                        'tax_category_id' => $item['tax_category_id'],
                        'tax_rate' => $item['tax_rate'],
                        'tax_amount' => $item['tax_amount'],
                        'grand_total' => $grandTotal,
                        'status' => $status
                    ]);
                    $totalAmountOfGRN += $afterDiscountTotal;
//                    $productDetails = RawProduct::query()->find($item['raw_product_id']);

                    $this->doAccountTransaction(
                        $rawMaterialAccount->account_id,
                        $rawMaterialAccount->increase,
                        'Raw Product of has been purchased of quantity ' . $item['received_quantity'],
                        ($item['received_quantity'] * $item['unit_price']),
                        'good_receive_note',
                        GoodReceiveNote::class,
                        $goodReceiveNote->id,
                    );

                    /* Raw Product Stock Maintaining */
                    $rawProductStockDetail = ProductStock::query()
                        ->where('stock_type', 'raw_product')
                        ->where('raw_product_id', $goodReceiveNoteItem->raw_product_id)
                        ->first();

                    if ($rawProductStockDetail) {
                        // Update existing stock record
                        $totalProductStock = $rawProductStockDetail->quantity + $goodReceiveNoteItem->received_quantity;
                        $rawProductStockDetail->update([
                            'quantity' => $totalProductStock,
                            'stock_status' => $totalProductStock > 0 ? 'in_stock' : 'out_of_stock',
                            'no_of_revision' => $rawProductStockDetail->no_of_revision + 1,
                            'is_revised' => true
                        ]);
                    } else {
                        // Create new stock record if doesn't exist
                        ProductStock::create([
                            'company_id' => auth()->user()->company_id ?? null,
                            'branch_id' => auth()->user()->branch_id ?? null,
                            'stock_type' => 'raw_product',
                            'raw_product_id' => $goodReceiveNoteItem->raw_product_id,
                            'unit_id' => $goodReceiveNoteItem->unit_id,
                            'quantity' => $goodReceiveNoteItem->received_quantity,
                            'stock_status' => 'in_stock',
                            'no_of_revision' => 0,
                            'is_revised' => false
                        ]);
                    }

                    // Create stock movement record for audit trail
                    StockMovement::createMovement(
                        $goodReceiveNoteItem->raw_product_id,
                        'in',
                        $goodReceiveNoteItem->received_quantity,
                        'grn',
                        $goodReceiveNote->id,
                        "Stock received via GRN #{$goodReceiveNote->grn_number}"
                    );
                }
            }

            $this->doAccountTransaction(
                $unBilledPayableAccount->account_id,
                $unBilledPayableAccount->increase,
                'Un billed account payable account credited',
                $totalAmountOfGRN,
                'good_receive_note',
                GoodReceiveNote::class,
                $goodReceiveNote->id,
            );

            // Update LPO statuses for all affected LPOs
            foreach ($updatedLpoIds as $lpoId) {
                $this->updateLpoStatus($lpoId);
            }

            // Update LPOs to mark them as converted to GRN
            if ($request->local_purchase_order_ids) {
                $lpoIds = explode(',', $request->local_purchase_order_ids);
                LocalPurchaseOrder::whereIn('id', $lpoIds)->update([
                    'converted_grn_id' => $goodReceiveNote->id
                ]);
            }

            return $goodReceiveNote;
        }, 'Good Receive Note created successfully.', 'Good Receive Note creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(GoodReceiveNote $goodReceiveNote)
    {
        return $this->doDBTransaction(function () use ($goodReceiveNote) {
            return GoodReceiveNote::query()
                ->with('user', 
                'rawProducts', 
                'receivedBy', 
                'verifiedBy',
                'vendor',
                'linkedLocalPurchaseOrders',
                'convertedVendorBill')
                ->find($goodReceiveNote->id);
        }, 'Good Receive Note retrieved successfully.', 'Good Receive Note retrieval failed.');
    }

    public function printGoodReceiveNotes(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $goodReceiveNotes = GoodReceiveNote::query()
                ->with('user',
                 'rawProducts',
                  'vendor',
                  'receivedBy',
                  'verifiedBy',
                   'linkedLocalPurchaseOrders')
                ->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'Good Receive Note Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Good Receive Note Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($goodReceiveNotes as $goodReceiveNote) {
                $this->recordActivity($goodReceiveNote, $message, $event);
            }
            return $goodReceiveNotes;
        }, 'Good Receive Notes retrieved successfully.', 'Good Receive Notes retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(GoodReceiveNote $goodReceiveNote)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, GoodReceiveNote $goodReceiveNote)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(GoodReceiveNote $goodReceiveNote)
    {
        //
    }

    public function pendingGoodReceiveNotes(Vendor $vendor)
    {
        return $this->doDBTransaction(function () use ($vendor) {
            return GoodReceiveNote::query()
                ->with('rawProducts', 'linkedLocalPurchaseOrders')
                ->whereIn('status', ['Pending', 'Partial'])
                ->where('vendor_id', $vendor->id)
                ->get();
        }, 'Pending Good Receive Notes retrieved successfully.', 'Pending Good Receive Notes retrieval failed.');
    }

  

    /**
     * Get pending GRNs for vendor with detailed item information for billing
     */
    public function pendingGrnItemsForVendorBill(Vendor $vendor)
    {
        return $this->doDBTransaction(function () use ($vendor) {
            $pendingGrns = GoodReceiveNote::query()
                ->with(['rawProducts.rawProduct', 'rawProducts.unit', 'rawProducts.taxCategory'])
                ->whereIn('status', ['Pending', 'Partial', 'Completed'])
                ->where('vendor_id', $vendor->id)
                ->whereNotIn('status', ['Billed']) // Exclude fully billed GRNs
                ->where('all_items_converted', false) // Exclude GRNs where all items are converted
                ->get();

            // Format the data for frontend consumption
            $grnData = [];
            foreach ($pendingGrns as $grn) {
                $grnItems = [];
                foreach ($grn->rawProducts as $item) {
                    // Check how much of this item has already been billed
                    $alreadyBilled = VendorBillItem::where('grn_id', $grn->id)
                        ->where('raw_product_id', $item->raw_product_id)
                        ->sum('quantity');
                    
                    $availableQuantity = $item->received_quantity - $alreadyBilled;
                    
                    // Only include items that have remaining quantity to bill
                    if ($availableQuantity > 0) {
                        $grnItems[] = [
                            'grn_item_id' => $item->id,
                            'raw_product_id' => $item->raw_product_id,
                            'raw_product' => $item->rawProduct,
                            'unit' => $item->unit,
                            'tax_category' => $item->taxCategory,
                            'received_quantity' => $item->received_quantity,
                            'already_billed' => $alreadyBilled,
                            'available_quantity' => $availableQuantity,
                            'unit_price' => $item->unit_price,
                            'tax_rate' => $item->tax_rate,
                            'tax_amount' => $item->tax_amount,
                            'grand_total' => $item->grand_total,
                            'description' => $item->description,
                        ];
                    }
                }
                
                // Only include GRNs that have available items to bill
                if (!empty($grnItems)) {
                    $grnData[] = [
                        'grn_id' => $grn->id,
                        'grn_number' => $grn->grn_number,
                        'grn_date' => $grn->created_at,
                        'status' => $grn->status,
                        'converted_bill_id' => $grn->converted_bill_id,
                        'all_items_converted' => $grn->all_items_converted,
                        'items' => $grnItems
                    ];
                }
            }

            return $grnData;
        }, 'Pending GRN items retrieved successfully.', 'Failed to retrieve pending GRN items.');
    }

    /**
     * Convert Local Purchase Order to Good Receive Note
     */
    public function convertFromLPO(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $data = $request->validate([
                'local_purchase_order_id' => 'required|exists:local_purchase_orders,id',
                'grn_date' => 'required|date',
                'description' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.lpo_item_id' => 'required|exists:local_purchase_order_items,id',
                'items.*.raw_product_id' => 'required|exists:raw_products,id',
                'items.*.quantity' => 'required|numeric|min:0',
                'items.*.description' => 'nullable|string'
            ]);

            // Get the LPO and validate it belongs to the current user's company/branch
            $lpo = LocalPurchaseOrder::findOrFail($data['local_purchase_order_id']);
            
            // Check if LPO already converted to GRN
            if ($lpo->converted_grn_id) {
                throw new \Exception("This LPO #{$lpo->po_number} has already been converted to GRN #{$lpo->converted_grn_id}");
            }
            
            // Validate that the LPO items belong to the specified LPO
            $lpoItemIds = collect($data['items'])->pluck('lpo_item_id')->toArray();
            $validLpoItems = LocalPurchaseOrderItem::where('local_purchase_order_id', $data['local_purchase_order_id'])
                ->whereIn('id', $lpoItemIds)
                ->get();
            
            if ($validLpoItems->count() !== count($lpoItemIds)) {
                throw new \Exception('Some LPO items do not belong to the specified Local Purchase Order.');
            }

            // Validate quantities don't exceed remaining quantities
            foreach ($data['items'] as $item) {
                $lpoItem = $validLpoItems->where('id', $item['lpo_item_id'])->first();
                $remainingQuantity = $lpoItem->quantity - $lpoItem->received_quantity;
                
                if ($item['quantity'] > $remainingQuantity) {
                    throw new \Exception("Quantity ({$item['quantity']}) exceeds remaining quantity ({$remainingQuantity}) for LPO item.");
                }
            }

            // Get accounting configurations
            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for stock.');
            }

            $unBilledPayableAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'un_billed_payable_account_id')
                ->first();
            if (!$unBilledPayableAccount) {
                throw new \Exception('Please select an account for un billed payable.');
            }

            // Create GRN
            $grn = GoodReceiveNote::create([
                'grn_number' => generateCode('good_receive_note')['good_receive_note'],
                'vendor_id' => $lpo->vendor_id,
                'vendor_representative_id' => $lpo->vendor_representative_id,
                'status' => StatusEnum::Pending->value,
                'type' => PurchaseTypeEnum::MATERIAL->value,
                'generation_type' => GenerationTypeEnum::MANUAL->value,
                'description' => $data['description'] ?? "GRN from LPO #{$lpo->po_number}",
            ]);

            // Link GRN with LPO
            $grn->linkedLocalPurchaseOrders()->create([
                'local_purchase_order_id' => $data['local_purchase_order_id']
            ]);

            $totalAmountOfGRN = 0;

            // Create GRN items
            foreach ($data['items'] as $item) {
                $lpoItem = $validLpoItems->where('id', $item['lpo_item_id'])->first();
                
                // Calculate financial values
                $beforeTaxTotal = $item['quantity'] * $lpoItem->unit_price;
                $discountAmount = 0;

                if ($lpoItem->discount_type) {
                    if ($lpoItem->discount_type === 'percentage') {
                        $discountAmount = ($beforeTaxTotal * $lpoItem->discount_amount_rate) / 100;
                    } else {
                        $discountAmount = $lpoItem->discount_amount_rate;
                    }
                }

                $afterDiscountTotal = $beforeTaxTotal - $discountAmount;
                $taxAmount = ($afterDiscountTotal * $lpoItem->tax_rate) / 100;
                $grandTotal = $afterDiscountTotal + $taxAmount;

                // Create GRN item
                $grnItem = $grn->rawProducts()->create([
                    'local_purchase_order_id' => $data['local_purchase_order_id'],
                    'local_purchase_order_item_id' => $item['lpo_item_id'],
                    'raw_product_id' => $item['raw_product_id'],
                    'quantity' => $lpoItem->quantity,
                    'received_quantity' => $item['quantity'],
                    'unit_id' => $lpoItem->unit_id,
                    'unit_price' => $lpoItem->unit_price,
                    'total_price' => $beforeTaxTotal,
                    'description' => $item['description'] ?? $lpoItem->description,
                    'discount_type' => $lpoItem->discount_type,
                    'discount_amount_rate' => $lpoItem->discount_amount_rate,
                    'sub_total' => $afterDiscountTotal,
                    'tax_category_id' => $lpoItem->tax_category_id,
                    'tax_rate' => $lpoItem->tax_rate,
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'status' => StatusEnum::Completed->value
                ]);

                $totalAmountOfGRN += $afterDiscountTotal;

                // Update LPO item received quantity
                $newReceivedQuantity = $lpoItem->received_quantity + $item['quantity'];
                $lpoItem->update([
                    'received_quantity' => $newReceivedQuantity,
                    'status' => $newReceivedQuantity >= $lpoItem->quantity ? StatusEnum::Completed->value : StatusEnum::Partial->value
                ]);

                // Create accounting transaction for inventory
                $this->doAccountTransaction(
                    $rawMaterialAccount->account_id,
                    $rawMaterialAccount->increase,
                    'Raw Product purchased of quantity ' . $item['quantity'],
                    ($item['quantity'] * $lpoItem->unit_price),
                    'good_receive_note',
                    GoodReceiveNote::class,
                    $grn->id,
                );

                // Update stock
                $rawProductStockDetail = ProductStock::query()
                    ->where('stock_type', 'raw_product')
                    ->where('raw_product_id', $grnItem->raw_product_id)
                    ->first();

                if ($rawProductStockDetail) {
                    $totalProductStock = $rawProductStockDetail->quantity + $grnItem->received_quantity;
                    $rawProductStockDetail->update([
                        'quantity' => $totalProductStock,
                        'stock_status' => $totalProductStock > 0 ? 'in_stock' : 'out_of_stock',
                        'no_of_revision' => $rawProductStockDetail->no_of_revision + 1,
                        'is_revised' => true
                    ]);
                } else {
                    ProductStock::create([
                        'company_id' => auth()->user()->company_id ?? null,
                        'branch_id' => auth()->user()->branch_id ?? null,
                        'stock_type' => 'raw_product',
                        'raw_product_id' => $grnItem->raw_product_id,
                        'unit_id' => $grnItem->unit_id,
                        'quantity' => $grnItem->received_quantity,
                        'stock_status' => 'in_stock',
                        'no_of_revision' => 0,
                        'is_revised' => false
                    ]);
                }

                // Create stock movement record
                StockMovement::createMovement(
                    $grnItem->raw_product_id,
                    'in',
                    $grnItem->received_quantity,
                    'grn',
                    $grn->id,
                    "Stock received via GRN #{$grn->grn_number} (from LPO #{$lpo->po_number})"
                );
            }

            // Create accounting transaction for un-billed payable
            $this->doAccountTransaction(
                $unBilledPayableAccount->account_id,
                $unBilledPayableAccount->increase,
                'Un billed account payable account credited',
                $totalAmountOfGRN,
                'good_receive_note',
                GoodReceiveNote::class,
                $grn->id,
            );

            // Update LPO status
            $this->updateLpoStatus($data['local_purchase_order_id']);

            // Mark LPO as converted to GRN
            $lpo->update(['converted_grn_id' => $grn->id]);

            return response()->json([
                'success' => true,
                'message' => 'LPO converted to GRN successfully',
                'data' => $grn->load(['rawProducts.rawProduct', 'rawProducts.unit', 'vendor'])
            ]);
        }, 'LPO converted to GRN successfully', 'Failed to convert LPO to GRN');
    }
}
