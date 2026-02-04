<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Enums\GenerationTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Attachment;
use App\Models\General\Upload;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\LocalPurchaseOrder;
use App\Models\Purchase\LocalPurchaseOrderItem;
use App\Models\Purchase\PurchaseRequisition;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

class LocalPurchaseOrderController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return LocalPurchaseOrder::query()
                ->with([
                    'vendor',
                    'user',
                    'rawMaterials',
                    'vendorRepresentative',
                    'requestedBy',
                    'receivedBy',
                    'currency'
                ])
                ->get();
        }, 'Local Purchase Orders retrieved successfully.', 'Local Purchase Orders retrieval failed.');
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
            
            // Validate the request
            $validated = $request->validate([
                // Basic Details
                'po_type' => 'required|string|in:Finish Goods,Raw Material,Miscellaneous',
                'po_number' => 'required|string|unique:local_purchase_orders',
                'internal_document_number' => 'nullable|string',
                
                // Payment Terms
                'currency_id' => 'required|exists:currencies,id',
                'requested_by_id' => 'required|exists:users,id',
                'payment_terms_in_days' => 'string|nullable',
                
                // Receiving Details
                'receiving_location' => 'nullable|string',
                'received_by_id' => 'nullable|exists:users,id',
                'delivered_by' => 'nullable|string',
                'delivery_instructions' => 'nullable|string',
                'shipping_method' => 'nullable|string|in:air,sea,road',
                
                // Vendor Details
                'vendor_type' => 'required|string|in:existing,walk_in',
                'vendor_id' => 'required_if:vendor_type,existing|exists:vendors,id',
                'vendor_representative_id' => 'nullable|exists:vendor_representatives,id',
                
                // Walk-in vendor fields
                'walk_in_name' => 'required_if:vendor_type,walk_in|nullable|string',
                'walk_in_email' => 'nullable|email',
                'walk_in_phone' => 'required_if:vendor_type,walk_in|nullable|string',
                'walk_in_trn' => 'nullable|string',
                'walk_in_address' => 'required_if:vendor_type,walk_in|nullable|string',
                
                // Other fields
                'terms_conditions' => 'nullable|string',
                'user_id' => 'required|exists:users,id',
                'department_id' => 'nullable|exists:departments,id',
                'designation_id' => 'nullable|exists:designations,id',
                'description' => 'nullable|string',
                'delivery_due_in_days' => 'nullable|integer|min:0',
                'delivery_due_date' => 'nullable|date',
                
                // Items
                'items' => 'required|array|min:1',
                'items.*.description' => 'required|string',
                'items.*.unit' => 'required|string',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit_price' => 'required|numeric|min:0',
                'items.*.tax_rate' => 'required|numeric|min:0|max:100',
                'items.*.discount_type' => 'nullable|in:percentage,fixed',
                'items.*.discount_amount_rate' => 'nullable|numeric|min:0',
                'items.*.raw_product_id' => 'nullable|exists:raw_products,id',
                'items.*.unit_id' => 'nullable|exists:units,id',
                'items.*.tax_category_id' => 'nullable|exists:tax_categories,id',
                
                // Attachments
                'attachments' => 'nullable|array',
                'attachments.*.name' => 'required_with:attachments|string',
                'attachments.*.description' => 'nullable|string',
                'attachments.*.file' => 'nullable|file',
                'attachments.*.document' => 'nullable|file',
                'attachments.*.file_type' => 'nullable|string',
            ]);

            // Custom validation for attachments - ensure at least one file field is provided
            if (isset($request->attachments)) {
                foreach ($request->attachments as $index => $attachment) {
                    if (!isset($attachment['file']) && !isset($attachment['document'])) {
                        throw new \Exception("Either file or document is required for attachment at index {$index}.");
                    }
                }
            }

            $isOverallDiscount = $request->is_overall_discount ? 1 : 0;

            // Create the purchase order
            $purchaseOrder = LocalPurchaseOrder::create([
                'po_number' => $validated['po_number'],
                'po_type' => $validated['po_type'],
                'internal_document_number' => $validated['internal_document_number'] ?? null,
                'currency_id' => $validated['currency_id'],
                'requested_by_id' => $validated['requested_by_id'],
                'is_overall_discount' => $isOverallDiscount,
                'payment_terms_in_days' => $validated['payment_terms_in_days'] ?? 0,
                'receiving_location' => $validated['receiving_location'] ?? null,
                'received_by_id' => $validated['received_by_id'] ?? null,
                'delivered_by' => $validated['delivered_by'] ?? null,
                'delivery_instructions' => $validated['delivery_instructions'] ?? null,
                'shipping_method' => $validated['shipping_method'] ?? null,
                'vendor_type' => $validated['vendor_type'],
                'vendor_id' => $validated['vendor_type'] === 'existing' ? $validated['vendor_id'] : null,
                'vendor_representative_id' => $validated['vendor_representative_id'] ?? null,
                'walk_in_name' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_name'] : null,
                'walk_in_email' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_email'] : null,
                'walk_in_phone' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_phone'] : null,
                'walk_in_trn' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_trn'] : null,
                'walk_in_address' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_address'] : null,
                'terms_conditions' => $validated['terms_conditions'] ?? null,
                'user_id' => $validated['user_id'],
                'department_id' => $validated['department_id'] ?? null,
                'designation_id' => $validated['designation_id'] ?? null,
                'description' => $validated['description'] ?? null,
                'delivery_due_in_days' => $validated['delivery_due_in_days'] ?? null,
                'delivery_due_date' => isset($validated['delivery_due_date']) ? Carbon::parse($validated['delivery_due_date'])->format('Y-m-d') : null,
                'status' => StatusEnum::Pending->value,
                'type' => $validated['po_type'], // For backward compatibility
                'generation_type' => GenerationTypeEnum::MANUAL->value,
            ]);

            // Create purchase order items
            foreach ($validated['items'] as $item) {
                $beforeTaxTotal = $item['quantity'] * $item['unit_price'];
                $discountAmount = 0;

                if (isset($item['discount_type']) && isset($item['discount_amount_rate'])) {
                    if ($item['discount_type'] === 'percentage') {
                        $discountAmount = ($beforeTaxTotal * $item['discount_amount_rate']) / 100;
                    } else {
                        $discountAmount = $item['discount_amount_rate'];
                    }
                }

                $afterDiscountTotal = $beforeTaxTotal - $discountAmount;
                $taxAmount = ($afterDiscountTotal * $item['tax_rate']) / 100;
                $grandTotal = $afterDiscountTotal + $taxAmount;

                LocalPurchaseOrderItem::create([
                    'local_purchase_order_id' => $purchaseOrder->id,
                    'description' => $item['description'],
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total_price' => $beforeTaxTotal,
                    'discount_type' => $item['discount_type'] ?? null,
                    'discount_amount_rate' => $item['discount_amount_rate'] ?? 0,
                    'sub_total' => $afterDiscountTotal,
                    'tax_rate' => $item['tax_rate'],
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'status' => StatusEnum::Pending->value,
                    'received_quantity' => 0,
                    'purchase_requisition_item_id' => null,
                    'purchase_requisition_id' => null,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'unit_id' => $item['unit_id'] ?? null,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                ]);
            }

            // Handle attachments if provided
            if (isset($validated['attachments']) && is_array($validated['attachments']) && count($validated['attachments']) > 0) {
                foreach ($validated['attachments'] as $attachment) {
                    // Get the file from either 'file' or 'document' field
                    $file = $attachment['file'] ?? $attachment['document'] ?? null;
                    
                    if ($file) {
                        $fileId = uploadMedia($file, 'local_purchase_order');
                        if ($fileId) {
                            $purchaseOrder->attachments()->create([
                                'name' => $attachment['name'],
                                'file_id' => $fileId,
                                'source_id' => $purchaseOrder->id,
                                'source_type' => LocalPurchaseOrder::class,
                                'attachment_for' => 'local_purchase_order',
                                'description' => $attachment['description'] ?? null,
                            ]);
                        } else {
                            throw new \Exception('Failed to upload file: ' . $attachment['name']);
                        }
                    }
                }
            }

            return $purchaseOrder->load(['vendor', 'requestedBy', 'receivedBy', 'rawMaterials']);
            
        }, 'Local Purchase Order created successfully.', 'Local Purchase Order creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(LocalPurchaseOrder $localPurchaseOrder)
    {
        return $this->doDBTransaction(function () use ($localPurchaseOrder) {
            return LocalPurchaseOrder::query()
                ->with([
                    'vendor', 
                    'user',
                    'vendorRepresentative', 
                    'requestedBy', 
                    'receivedBy', 
                    'rawMaterials',
                    'currency',
                    'attachments'
                ])
                ->find($localPurchaseOrder->id);
        }, 'Local Purchase Order retrieved successfully.', 'Local Purchase Order retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(LocalPurchaseOrder $localPurchaseOrder)
    {
        return $this->doDBTransaction(function () use ($localPurchaseOrder) {
            return LocalPurchaseOrder::query()
                ->with([
                    'vendor', 
                    'user',
                    'vendorRepresentative', 
                    'requestedBy', 
                    'receivedBy', 
                    'rawMaterials',
                    'currency',
                    'attachments'
                ])
                ->find($localPurchaseOrder->id);
        }, 'Local Purchase Order data retrieved for editing successfully.', 'Local Purchase Order data retrieval failed.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, LocalPurchaseOrder $localPurchaseOrder)
    {
        return $this->doDBTransaction(function () use ($request, $localPurchaseOrder) {
            
            // Check if the PO is editable (not in completed or finalized status)
            if ($localPurchaseOrder->status === StatusEnum::Completed->value) {
                throw new \Exception('Cannot edit a completed Purchase Order.');
            }
            
            // Validate the request
            $validated = $request->validate([
                // Basic Details
                'po_type' => 'required|string|in:Finish Goods,Raw Material,Miscellaneous',
                'po_number' => 'required|string|unique:local_purchase_orders,po_number,' . $localPurchaseOrder->id,
                'internal_document_number' => 'nullable|string',
                
                // Payment Terms
                'currency_id' => 'required|exists:currencies,id',
                'requested_by_id' => 'required|exists:users,id',
                'payment_terms_in_days' => 'integer|min:0',
                
                // Receiving Details
                'receiving_location' => 'nullable|string',
                'received_by_id' => 'nullable|exists:users,id',
                'delivered_by' => 'nullable|string',
                'delivery_instructions' => 'nullable|string',
                'shipping_method' => 'nullable|string|in:air,sea,road',
                
                // Vendor Details
                'vendor_type' => 'required|string|in:existing,walk_in',
                'vendor_id' => 'required_if:vendor_type,existing|exists:vendors,id',
                'vendor_representative_id' => 'nullable|exists:vendor_representatives,id',
                
                // Walk-in vendor fields
                'walk_in_name' => 'required_if:vendor_type,walk_in|nullable|string',
                'walk_in_email' => 'nullable|email',
                'walk_in_phone' => 'required_if:vendor_type,walk_in|nullable|string',
                'walk_in_trn' => 'nullable|string',
                'walk_in_address' => 'required_if:vendor_type,walk_in|nullable|string',
                
                // Other fields
                'terms_conditions' => 'nullable|string',
                'user_id' => 'required|exists:users,id',
                'department_id' => 'nullable|exists:departments,id',
                'designation_id' => 'nullable|exists:designations,id',
                'description' => 'nullable|string',
                'delivery_due_in_days' => 'nullable|integer|min:0',
                'delivery_due_date' => 'nullable|date',
                
                // Items
                'items' => 'required|array|min:1',
                'items.*.id' => 'nullable|exists:local_purchase_order_items,id',
                'items.*.description' => 'required|string',
                'items.*.unit' => 'required|string',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit_price' => 'required|numeric|min:0',
                'items.*.tax_rate' => 'required|numeric|min:0|max:100',
                'items.*.discount_type' => 'nullable|in:percentage,fixed',
                'items.*.discount_amount_rate' => 'nullable|numeric|min:0',
                'items.*.raw_product_id' => 'nullable|exists:raw_products,id',
                'items.*.unit_id' => 'nullable|exists:units,id',
                
                // Attachments
                'attachments' => 'nullable|array',
                'attachments.*.id' => 'nullable|integer',
                'attachments.*.name' => 'required_with:attachments|string',
                'attachments.*.description' => 'nullable|string',
                'attachments.*.file' => 'nullable|file',
                'attachments.*.document' => 'nullable|file',
                'attachments.*.file_type' => 'nullable|string',
                'attachments.*.is_existing' => 'nullable|boolean',
                
                // Deleted attachments
                'deleted_attachment_ids' => 'nullable|array',
                'deleted_attachment_ids.*' => 'integer|exists:attachments,id',
            ]);

            // Custom validation for attachments - new attachments need a file, existing ones don't
            if (isset($request->attachments)) {
                foreach ($request->attachments as $index => $attachment) {
                    $isExisting = (isset($attachment['is_existing']) && $attachment['is_existing']) || isset($attachment['id']);
                    $hasFile = isset($attachment['file']) || isset($attachment['document']);
                    
                    if (!$isExisting && !$hasFile) {
                        throw new \Exception("New attachments must have either file or document field at index {$index}.");
                    }
                }
            }

            $isOverallDiscount = $request->is_overall_discount ? 1 : 0;

            // Update the purchase order
            $localPurchaseOrder->update([
                'po_number' => $validated['po_number'],
                'po_type' => $validated['po_type'],
                'internal_document_number' => $validated['internal_document_number'] ?? null,
                'currency_id' => $validated['currency_id'],
                'requested_by_id' => $validated['requested_by_id'],
                'is_overall_discount' => $isOverallDiscount,
                'payment_terms_in_days' => $validated['payment_terms_in_days'] ?? 0,
                'receiving_location' => $validated['receiving_location'] ?? null,
                'received_by_id' => $validated['received_by_id'] ?? null,
                'delivered_by' => $validated['delivered_by'] ?? null,
                'delivery_instructions' => $validated['delivery_instructions'] ?? null,
                'shipping_method' => $validated['shipping_method'] ?? null,
                'vendor_type' => $validated['vendor_type'],
                'vendor_id' => $validated['vendor_type'] === 'existing' ? $validated['vendor_id'] : null,
                'vendor_representative_id' => $validated['vendor_representative_id'] ?? null,
                'walk_in_name' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_name'] : null,
                'walk_in_email' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_email'] : null,
                'walk_in_phone' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_phone'] : null,
                'walk_in_trn' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_trn'] : null,
                'walk_in_address' => $validated['vendor_type'] === 'walk_in' ? $validated['walk_in_address'] : null,
                'terms_conditions' => $validated['terms_conditions'] ?? null,
                'user_id' => $validated['user_id'],
                'department_id' => $validated['department_id'] ?? null,
                'designation_id' => $validated['designation_id'] ?? null,
                'description' => $validated['description'] ?? null,
                'delivery_due_in_days' => $validated['delivery_due_in_days'] ?? null,
                'delivery_due_date' => isset($validated['delivery_due_date']) ? Carbon::parse($validated['delivery_due_date'])->format('Y-m-d') : null,
                'type' => $validated['po_type'], // For backward compatibility
            ]);

            // Handle items - collect existing item IDs to track which ones to keep
            $submittedItemIds = [];
            
            foreach ($validated['items'] as $item) {
                $beforeTaxTotal = $item['quantity'] * $item['unit_price'];
                $discountAmount = 0;

                if (isset($item['discount_type']) && isset($item['discount_amount_rate'])) {
                    if ($item['discount_type'] === 'percentage') {
                        $discountAmount = ($beforeTaxTotal * $item['discount_amount_rate']) / 100;
                    } else {
                        $discountAmount = $item['discount_amount_rate'];
                    }
                }

                $afterDiscountTotal = $beforeTaxTotal - $discountAmount;
                $taxAmount = ($afterDiscountTotal * $item['tax_rate']) / 100;
                $grandTotal = $afterDiscountTotal + $taxAmount;

                $itemData = [
                    'local_purchase_order_id' => $localPurchaseOrder->id,
                    'description' => $item['description'],
                    'unit' => $item['unit'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total_price' => $beforeTaxTotal,
                    'discount_type' => $item['discount_type'] ?? null,
                    'discount_amount_rate' => $item['discount_amount_rate'] ?? 0,
                    'sub_total' => $afterDiscountTotal,
                    'tax_rate' => $item['tax_rate'],
                    'tax_amount' => $taxAmount,
                    'grand_total' => $grandTotal,
                    'status' => StatusEnum::Pending->value,
                    'purchase_requisition_item_id' => null,
                    'purchase_requisition_id' => null,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'unit_id' => $item['unit_id'] ?? null,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                ];

                // If item has ID, update existing item, otherwise create new
                if (isset($item['id']) && $item['id']) {
                    $existingItem = LocalPurchaseOrderItem::where('id', $item['id'])
                        ->where('local_purchase_order_id', $localPurchaseOrder->id)
                        ->first();
                    
                    if ($existingItem) {
                        $existingItem->update($itemData);
                        $submittedItemIds[] = $existingItem->id;
                    }
                } else {
                    // Create new item
                    $newItem = LocalPurchaseOrderItem::create($itemData);
                    $submittedItemIds[] = $newItem->id;
                }
            }

            // Delete items that are no longer in the submitted data
            LocalPurchaseOrderItem::where('local_purchase_order_id', $localPurchaseOrder->id)
                ->whereNotIn('id', $submittedItemIds)
                ->delete();

            // Handle deleted attachments
            if ($request->has('deleted_attachment_ids') && !empty($request->deleted_attachment_ids)) {
                foreach ($request->deleted_attachment_ids as $attachmentId) {
                    // Find the attachment and ensure it belongs to this LPO
                    $attachment = Attachment::where('id', $attachmentId)
                        ->where('source_id', $localPurchaseOrder->id)
                        ->where('source_type', LocalPurchaseOrder::class)
                        ->first();
                    
                    if ($attachment) {
                        $this->deleteAttachmentWithFile($attachment);
                    }
                }
            }

            // Handle existing and new attachments
            if (isset($validated['attachments']) && is_array($validated['attachments']) && count($validated['attachments']) > 0) {
                foreach ($validated['attachments'] as $attachment) {
                    if (isset($attachment['id'])) {
                        // Update existing attachment metadata
                        $existingAttachment = Attachment::where('id', $attachment['id'])
                            ->where('source_id', $localPurchaseOrder->id)
                            ->where('source_type', LocalPurchaseOrder::class)
                            ->first();
                        
                        if ($existingAttachment) {
                            $existingAttachment->update([
                                'name' => $attachment['name'],
                                'description' => $attachment['description'] ?? null,
                            ]);
                        }
                    } else if (isset($attachment['file']) || isset($attachment['document'])) {
                        // Create new attachment
                        $file = $attachment['file'] ?? $attachment['document'] ?? null;
                        
                        if ($file) {
                            $fileId = uploadMedia($file, 'local_purchase_order');
                            if ($fileId) {
                                $localPurchaseOrder->attachments()->create([
                                    'name' => $attachment['name'],
                                    'file_id' => $fileId,
                                    'source_id' => $localPurchaseOrder->id,
                                    'source_type' => LocalPurchaseOrder::class,
                                    'attachment_for' => 'local_purchase_order',
                                    'description' => $attachment['description'] ?? null,
                                ]);
                            } else {
                                throw new \Exception('Failed to upload file: ' . $attachment['name']);
                            }
                        }
                    }
                }
            }

            return $localPurchaseOrder->load(['vendor', 'requestedBy', 'receivedBy', 'rawMaterials']);
            
        }, 'Local Purchase Order updated successfully.', 'Local Purchase Order update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(LocalPurchaseOrder $localPurchaseOrder)
    {
        return $this->doDBTransaction(function () use ($localPurchaseOrder) {
            // Delete all attachments and their files
            $attachments = $localPurchaseOrder->attachments;
            foreach ($attachments as $attachment) {
                $this->deleteAttachmentWithFile($attachment);
            }
            
            // Delete the purchase order
            if ($localPurchaseOrder->delete()) {
                $localPurchaseOrder->localPurchaseOrderItems()->delete();
                if ($localPurchaseOrder->purchaseRequisition) {
                    $localPurchaseOrder->purchaseRequisition->update(['status' => StatusEnum::Pending]);
                }
            }
        }, 'Local Purchase Order deleted successfully.', 'Local Purchase Order deletion failed.');
    }

    public function getLocalPurchaseOrderByStatus()
    {
        return $this->doDBTransaction(function () {
            return LocalPurchaseOrder::with([
                'rawMaterials' => function ($query) {
                    $query->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
                        ->where('quantity', '>', 0);
                }
            ])
                ->whereHas('rawMaterials', function ($query) {
                    $query
                        ->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
                        ->where('quantity', '>', 0);
                })
                ->get();
        }, 'Local Purchase Orders retrieved successfully.', 'Local Purchase Orders retrieval failed.');
    }

    public function getLocalPurchaseOrderItems($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $localPurchaseOrder = LocalPurchaseOrder::query()
                ->with(['rawMaterials.rawProduct', 'rawMaterials.unitModel', 'rawMaterials.taxCategory'])
                ->findOrFail($id);

            $items = [];
            foreach ($localPurchaseOrder->rawMaterials as $item) {
                $remainingQuantity = $item->quantity - $item->received_quantity;
                
                if ($remainingQuantity > 0) {
                    $items[] = [
                        'id' => $item->id,
                        'quantity' => $item->quantity,
                        'remaining_quantity' => $remainingQuantity,
                        'raw_product_id' => $item->raw_product_id,
                        'description' => $item->description,
                        'raw_product' => $item->rawProduct,
                        'unit' => $item->unitModel,
                        'unit_price' => $item->unit_price,
                        'tax_rate' => $item->tax_rate,
                        'tax_category_id' => $item->tax_category_id,
                        'discount_type' => $item->discount_type,
                        'discount_amount_rate' => $item->discount_amount_rate,
                        'sub_total' => $item->sub_total,
                        'tax_amount' => $item->tax_amount,
                        'grand_total' => $item->grand_total,
                        'status' => $item->status,
                        'received_quantity' => $item->received_quantity
                    ];

                    $message = 'Items retrieved successfully';

                } else {

                    $message = 'No items found for this LPO (' . $localPurchaseOrder->po_number . ') because all items are received';
                }
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $items
            ]);
        }, 'Local Purchase Order Items retrieved successfully.', 'Local Purchase Order Items retrieval failed.');
    }

    /**
     * Get LPO items available for vendor bill conversion
     */
    public function getLpoItemsForVendorBillConversion($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $localPurchaseOrder = LocalPurchaseOrder::query()
                ->with(['rawMaterials.rawProduct', 'rawMaterials.unitModel', 'rawMaterials.taxCategory'])
                ->findOrFail($id);

            // Check if LPO already converted
            if ($localPurchaseOrder->converted_bill_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'This LPO has already been converted to a vendor bill.',
                    'data' => null
                ], 400);
            }

            if ($localPurchaseOrder->converted_grn_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'This LPO has already been converted to a GRN.',
                    'data' => null
                ], 400);
            }

            $items = [];
            foreach ($localPurchaseOrder->rawMaterials as $item) {
                $remainingQuantity = $item->quantity - $item->received_quantity;
                
                if ($remainingQuantity > 0) {
                    $items[] = [
                        'lpo_item_id' => $item->id,
                        'raw_product_id' => $item->raw_product_id,
                        'description' => $item->description,
                        'quantity' => $remainingQuantity,
                        'unit_price' => $item->unit_price,
                        'discount_amount' => $item->discount_amount_rate,
                        'tax_amount' => $item->tax_amount,
                        'sub_total' => $item->sub_total,
                        'grand_total' => $item->grand_total,
                        'raw_product' => $item->rawProduct,
                        'unit' => $item->unitModel,
                        'tax_category' => $item->taxCategory,
                        'tax_rate' => $item->tax_rate,
                        'tax_category_id' => $item->tax_category_id,
                        'discount_type' => $item->discount_type,
                        'discount_amount_rate' => $item->discount_amount_rate,
                        'status' => $item->status,
                        'received_quantity' => $item->received_quantity
                    ];
                }
            }

            if (empty($items)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No items available for conversion. All items have been received.',
                    'data' => null
                ], 400);
            }

            return response()->json([
                'success' => true,
                'message' => 'LPO items retrieved for vendor bill conversion',
                'data' => [
                    'lpo' => [
                        'id' => $localPurchaseOrder->id,
                        'po_number' => $localPurchaseOrder->po_number,
                        'vendor_id' => $localPurchaseOrder->vendor_id,
                        'vendor_type' => $localPurchaseOrder->vendor_type,
                        'vendor' => $localPurchaseOrder->vendor,
                        'currency_id' => $localPurchaseOrder->currency_id,
                        'currency' => $localPurchaseOrder->currency,
                        'payment_terms_in_days' => $localPurchaseOrder->payment_terms_in_days,
                        'description' => $localPurchaseOrder->description,
                    ],
                    'items' => $items
                ]
            ]);
        }, 'LPO items retrieved for vendor bill conversion successfully.', 'Failed to retrieve LPO items for vendor bill conversion.');
    }

    public function markComplete(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $items = LocalPurchaseOrderItem::query()
                ->whereIn('id', $request->ids)
                ->get();

            foreach ($items as $item) {
                $item->status = StatusEnum::Completed->value;
                $item->save();
            }
            return $items;
        }, 'Local Purchase Order marked as complete successfully.', 'Local Purchase Order completion failed.');
    }

    public function printLocalPurchaseOrder(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $localPurchaseOrders = LocalPurchaseOrder::query()
                ->with([
                    'vendor', 
                    'user', 
                    'vehicle', 
                    'vendorRepresentative', 
                    'rawMaterials', 
                    'currency',
                    'requestedBy',
                    'receivedBy',
                    'rawMaterials.rawProduct',
                    'rawMaterials.unitModel',
                    'rawMaterials.taxCategory',
                ])
                ->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'LPO Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'LPO Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($localPurchaseOrders as $localPurchaseOrder) {
                $this->recordActivity($localPurchaseOrder, $message, $event);
            }
            return $localPurchaseOrders;
        }, 'Local Purchase Order printed successfully.', 'Local Purchase Order printing failed.');
    }

    /**
     * Get Local Purchase Orders available for GRN by statuses
     */
    public function getByStatuses(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Default statuses that are available for GRN
            $statuses = $request->input('statuses', ['pending', 'partial']);
            
            return LocalPurchaseOrder::query()
                ->with([
                    'vendor',
                    'user',
                    'rawMaterials' => function($query) use ($statuses) {
                        $query->whereIn('status', $statuses)
                              ->whereRaw('quantity > received_quantity')
                              ->with('rawProduct', 'unitModel');
                    },
                    'vendorRepresentative',
                    'requestedBy',
                    'receivedBy',
                    'currency'
                ])
                ->whereHas('rawMaterials', function($query) use ($statuses) {
                    $query->whereIn('status', $statuses)
                          ->whereRaw('quantity > received_quantity');
                })
                ->get()
                ->filter(function($lpo) {
                    // Only return LPOs that have items available for receiving
                    return $lpo->rawMaterials->count() > 0;
                });
        }, 'Local Purchase Orders for GRN retrieved successfully.', 'Local Purchase Orders for GRN retrieval failed.');
    }

    /**
     * Delete a specific attachment
     */
    public function deleteAttachment(LocalPurchaseOrder $localPurchaseOrder, $attachmentId)
    {
        return $this->doDBTransaction(function () use ($localPurchaseOrder, $attachmentId) {
            // Find the attachment
            $attachment = $localPurchaseOrder->attachments()->findOrFail($attachmentId);
            
            // Delete the attachment with its file
            $this->deleteAttachmentWithFile($attachment);
            
            return ['message' => 'Attachment deleted successfully'];
        }, 'Local Purchase Order attachment deleted successfully.', 'Local Purchase Order attachment deletion failed.');
    }

    /**
     * Get pending Local Purchase Orders that haven't been fully billed yet
     */
    public function getPendingLocalPurchaseOrders()
    {
        return $this->doDBTransaction(function () {
            return LocalPurchaseOrder::query()
                ->with([
                    'vendor',
                    'vendorRepresentative',
                    'requestedBy',
                    'receivedBy', 
                    'currency'
                ])
                ->whereIn('status', ['pending', 'partial', 'approved'])
                ->whereNull('converted_bill_id')
                ->whereNull('converted_to_bill_at')
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                          ->from('vendor_bills')
                          ->whereColumn('vendor_bills.local_purchase_order_id', 'local_purchase_orders.id')
                          ->where('vendor_bills.status', '!=', 'cancelled')
                          ->whereNull('vendor_bills.deleted_at');
                })
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                          ->from('vendor_bills')
                          ->whereColumn('vendor_bills.po_id', 'local_purchase_orders.id')
                          ->where('vendor_bills.status', '!=', 'cancelled')
                          ->whereNull('vendor_bills.deleted_at');
                })
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($lpo) {
                    // Add calculated total amount
                    $totalAmount = $lpo->rawMaterials->sum('grand_total');
                    
                    return [
                        'id' => $lpo->id,
                        'po_number' => $lpo->po_number,
                        'lpo_number' => $lpo->po_number, // Alternative field name for frontend
                        'po_type' => $lpo->po_type,
                        'vendor_id' => $lpo->vendor_id,
                        'vendor' => $lpo->vendor ? [
                            'id' => $lpo->vendor->id,
                            'name' => $lpo->vendor->name,
                            'email' => $lpo->vendor->email,
                        ] : null,
                        'vendor_representative_id' => $lpo->vendor_representative_id,
                        'vendor_representative' => $lpo->vendorRepresentative ? [
                            'id' => $lpo->vendorRepresentative->id,
                            'name' => $lpo->vendorRepresentative->name,
                        ] : null,
                        'status' => $lpo->status,
                        'created_at' => $lpo->created_at,
                        'total_amount' => $totalAmount,
                        'currency_id' => $lpo->currency_id,
                        'payment_terms_in_days' => $lpo->payment_terms_in_days,
                        'terms_conditions' => $lpo->terms_conditions,
                        'po_date' => $lpo->created_at->format('Y-m-d'),
                        'delivery_due_date' => $lpo->delivery_due_date,
                        'description' => $lpo->description,
                        'requested_by' => $lpo->requestedBy ? [
                            'id' => $lpo->requestedBy->id,
                            'name' => $lpo->requestedBy->name,
                        ] : null,
                        'received_by' => $lpo->receivedBy ? [
                            'id' => $lpo->receivedBy->id,
                            'name' => $lpo->receivedBy->name,
                        ] : null,
                    ];
                });
        }, 'Pending Local Purchase Orders retrieved successfully.', 'Failed to retrieve pending Local Purchase Orders.');
    }

    /**
     * Helper method to safely delete attachment and its associated file
     */
    private function deleteAttachmentWithFile(Attachment $attachment)
    {
        try {
            // Delete the physical file if it exists
            if ($attachment->file && $attachment->file->path) {
                $filePath = public_path($attachment->file->path);
                if (File::exists($filePath)) {
                    File::delete($filePath);
                }
                
                // Delete the upload record
                $attachment->file->delete();
            }
            
            // Delete the attachment record
            $attachment->delete();
            
            return true;
        } catch (\Exception $e) {
            Log::error('Failed to delete attachment with ID: ' . $attachment->id . '. Error: ' . $e->getMessage());
            return false;
        }
    }
}
