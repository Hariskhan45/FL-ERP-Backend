<?php

namespace App\Http\Controllers\API\Sale;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\StatusTracking;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerType;
use App\Models\General\ContactPerson;
use App\Models\Sale\SaleOrder;
use App\Models\Sale\SaleOrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleOrderController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return SaleOrder::query()
                    ->with([
                        'customer',
                        'contactPerson',
                        'salesperson',
                        'quotation',
                        'saleInvoice',
                        'statusTracking'
                    ])
                    ->get();
            },
            'Sale Order retrieved successfully.',
            'Sale Order retrieval failed.'
        );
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
        $request->merge([
            'quotation_id' => $request->quotation_id == 0 ? null : $request->quotation_id,
            'sale_invoice_id' => $request->sale_invoice_id == 0 ? null : $request->sale_invoice_id,
        ]);

        $request->validate([
            'order_for' => 'required|in:1,2,3',
            'quotation_id' => 'nullable|exists:quotations,id',
            'sale_invoice_id' => 'nullable|exists:sale_invoices,id',
            'batch_numbers' => 'nullable',
            'po_number' => 'nullable',
            'discount_amount' => 'nullable|numeric',
            'is_overall_discount' => 'nullable|boolean',
            'delivery_due_in_days' => 'nullable|integer|min:1',
            'delivery_due_date' => 'nullable|date|date_format:Y-m-d',
            'terms_conditions' => 'nullable',
            'order_date' => 'nullable|date|date_format:Y-m-d',
            'salesperson_id' => 'required|exists:users,id',
            'customer_type' => 'required|in:walk-in,existing',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'is_same_as_customer' => 'nullable',
            'received_by' => 'nullable|string',
            'delivery_country_id' => 'nullable|exists:countries,id',
            'delivery_state_id' => 'nullable|exists:states,id',
            'delivery_city_id' => 'nullable|exists:cities,id',
            'delivery_address' => 'nullable|string',
            'delivery_zip_code' => 'nullable|string',
            'shipping_terms' => 'nullable|string',
            'shipping_method' => 'nullable|string',
            'delivery_date' => 'nullable|date|date_format:Y-m-d',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'contact_person_id' => 'required_if:customer_type,existing|exists:contact_persons,id',
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string',
            'items.*.product_assembly_id' => 'nullable',
            'items.*.raw_product_id' => 'nullable|exists:raw_products,id',
            'items.*.capacity' => 'nullable|numeric',
            'items.*.quantity' => 'required|numeric',
            'items.*.delivered_quantity' => 'required|numeric',
            'items.*.sale_price' => 'required|numeric',
            'items.*.discount_amount' => 'nullable|numeric',
            'items.*.sub_total' => 'required|numeric',
            'items.*.tax_category_id' => 'required|exists:tax_categories,id',
            'items.*.tax_rate' => 'required|numeric',
            'items.*.tax_amount' => 'required|numeric',
            'items.*.grand_total' => 'required|numeric',
            'attachments' => 'nullable|array',
            'attachments.*.document' => 'nullable|file',
            'attachments.*.name' => 'required_with:attachments.*.document',
            'attachments.*.description' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $customerId = null;
                $contactPersonId = null;
                
                if ($request->customer_type == "existing") {
                    $customer = Customer::query()->find($request->customer_id);
                    $address = $customer->addresses()->first();
                    
                    $customerAddress = '';
                    if ($address) {
                        $customerAddress = optional($address->city)->name . ', ' .
                            optional($address->state)->name . ', ' .
                            optional($address->country)->name . ', ' .
                            $address->address . ', ' .
                            $address->postal_code;
                    }
                    
                    $request->merge([
                        'customer_name' => $customer->name,
                        'customer_email' => $customer->email,
                        'customer_phone' => $customer->phone,
                        'customer_trn' => $customer->tax_registration,
                        'customer_address' => $customerAddress,
                    ]);
                    
                    $customerId = $customer->id;
                    $contactPersonId = $request->contact_person_id;
                } else {
                    // Handle walk-in customer - similar to quotation logic
                    $walkInCustomerType = CustomerType::where('name', 'Walk-in')
                        ->orWhere('name', 'walk-in')
                        ->first();
                    
                    // If we couldn't find a walk-in customer type, create one
                    if (!$walkInCustomerType) {
                        $walkInCustomerType = CustomerType::create([
                            'name' => 'Walk-in',
                            'description' => 'Walk-in customers',
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id()
                        ]);
                    }
                    
                    // Check if a customer with this phone already exists
                    $existingCustomer = Customer::where('phone', $request->customer_phone);
                    
                    // If we found a walk-in customer type, filter by that type ID
                    if ($walkInCustomerType) {
                        $existingCustomer = $existingCustomer->where('customer_type_id', $walkInCustomerType->id);
                    }
                    
                    $existingCustomer = $existingCustomer->first();
                    
                    if ($existingCustomer) {
                        $customerId = $existingCustomer->id;
                        
                        // Find existing contact person for this customer
                        $contactPerson = ContactPerson::where('relation_id', $existingCustomer->id)
                            ->where('relation_type', 2) // 2 = customer
                            ->first();
                        if ($contactPerson) {
                            $contactPersonId = $contactPerson->id;
                        }
                    } else {
                        // Create a new walk-in customer
                        $customer = Customer::create([
                            'customer_code' => generateCode('customer')['customer'],
                            'customer_type_id' => $walkInCustomerType->id,
                            'name' => $request->customer_name,
                            'email' => $request->customer_email ?? '',
                            'phone' => $request->customer_phone,
                            'tax_registration' => $request->customer_trn,
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id()
                        ]);
                        
                        $customerId = $customer->id;
                        
                        // Create contact person for walk-in customer
                        if ($request->customer_email || $request->customer_phone) {
                            $contactPerson = ContactPerson::create([
                                'relation_id' => $customer->id,
                                'relation_type' => 2, // 2 = customer
                                'name' => $request->customer_name,
                                'email' => $request->customer_email,
                                'phone' => $request->customer_phone,
                                'created_by' => auth()->id(),
                                'updated_by' => auth()->id()
                            ]);
                            $contactPersonId = $contactPerson->id;
                        }
                    }
                }
                $saleOrder = SaleOrder::query()
                    ->create([
                        'sale_order_code' => generateCode('sale_order')['sale_order'],
                        'order_for' => $request->order_for,
                        'quotation_id' => $request->quotation_id,
                        'sale_invoice_id' => $request->sale_invoice_id,
                        'batch_numbers' => $request->batch_numbers ?? [],
                        'po_number' => $request->po_number,
                        'discount_amount' => $request->discount_amount ?? 0,
                        'is_overall_discount' => (bool) $request->is_overall_discount,
                        'delivery_due_in_days' => $request->delivery_due_in_days,
                        'delivery_due_date' => $request->delivery_due_date,
                        'terms_conditions' => $request->terms_conditions,
                        'order_date' => $request->get('order_date', now()),
                        'salesperson_id' => $request->salesperson_id,
                        'customer_type' => $request->customer_type,
                        'customer_name' => $request->customer_name,
                        'customer_email' => $request->customer_email,
                        'customer_phone' => $request->customer_phone,
                        'customer_trn' => $request->customer_trn,
                        'customer_address' => $request->customer_address,
                        'customer_id' => $customerId,
                        'contact_person_id' => $contactPersonId,
                        'is_same_as_customer' => (int) ((bool) $request->is_same_as_customer),
                        'received_by' => $request->received_by,
                        'delivery_country_id' => $request->delivery_country_id,
                        'delivery_state_id' => $request->delivery_state_id,
                        'delivery_city_id' => $request->delivery_city_id,
                        'delivery_address' => $request->delivery_address,
                        'delivery_zip_code' => $request->delivery_zip_code,
                        'shipping_terms' => $request->shipping_terms,
                        'shipping_method' => $request->shipping_method,
                        'delivery_date' => $request->delivery_date,
                        'status' => 'Pending',
                    ]);

                // Update quotation status to Processed when converted to Sales Order
                if ($request->quotation_id) {
                    $quotation = \App\Models\Sale\Quotation::find($request->quotation_id);
                    if ($quotation) {
                        $quotation->status = 'Processed';
                        $quotation->save();
                    }
                }

                if (is_array($request->items) && count($request->items) > 0) {
                    $totalOrderAmount = 0;
                    
                    // Check if converting from quotation and get quotation items with discounts
                    $quotationItems = [];
                    $quotationHasOverallDiscount = false;
                    if ($request->quotation_id) {
                        $quotation = \App\Models\Sale\Quotation::with('quotationItems')->find($request->quotation_id);
                        if ($quotation) {
                            // Create a map of quotation items by raw_product_id for easy lookup
                            foreach ($quotation->quotationItems as $qItem) {
                                $key = $qItem->raw_product_id . '_' . ($qItem->product_assembly_id ?? 'null') . '_' . $qItem->capacity;
                                $quotationItems[$key] = $qItem;
                            }
                            
                            if ($quotation->is_overall_discount && $quotation->discount_amount > 0) {
                                $quotationHasOverallDiscount = true;
                            }
                        }
                    }
                    
                    foreach ($request->items as $item) {
                        $saleOrderItem = new SaleOrderItem();
                        $saleOrderItem->sale_order_id = $saleOrder->id;
                        $saleOrderItem->order_for = $request->order_for;
                        $saleOrderItem->description = $item['description'] ?? null;
                        
                        // Handle ID resolution
                        $sentId = $item['product_assembly_id'] ?? null;
                        $productAssemblyId = null;
                        $formulationId = null;

                        if ($sentId) {
                            if (ProductAssembly::where('id', $sentId)->exists()) {
                                $productAssemblyId = $sentId;
                            } elseif (Formulation::where('id', $sentId)->exists()) {
                                $formulationId = $sentId;
                            }
                        }
                        
                        $saleOrderItem->product_assembly_id = $productAssemblyId;
                        $saleOrderItem->formulation_id = $formulationId;
                        
                        $saleOrderItem->raw_product_id = $item['raw_product_id'] ?? null;
                        $saleOrderItem->capacity = $item['capacity'] ?? null;
                        $saleOrderItem->quantity = $item['quantity'];
                        $saleOrderItem->delivered_quantity = $item['delivered_quantity'];
                        $saleOrderItem->sale_price = $item['sale_price'];
                        
                        // Handle discount allocation
                        if ($request->quotation_id && !empty($quotationItems)) {
                            // Use discount from quotation item if available
                            $key = ($item['raw_product_id'] ?? 'null') . '_' . ($item['product_assembly_id'] ?? 'null') . '_' . ($item['capacity'] ?? 0);
                            if (isset($quotationItems[$key])) {
                                $saleOrderItem->discount_amount = $quotationItems[$key]->discount_amount ?? 0;
                            } else {
                                $saleOrderItem->discount_amount = $item['discount_amount'] ?? 0;
                            }
                        } else {
                            $saleOrderItem->discount_amount = $request->is_overall_discount ? 0 : ($item['discount_amount'] ?? 0);
                        }
                        
                        $saleOrderItem->sub_total = $item['sub_total'];
                        $saleOrderItem->tax_category_id = $item['tax_category_id'];
                        $saleOrderItem->tax_rate = $item['tax_rate'];
                        $saleOrderItem->tax_amount = $item['tax_amount'];
                        $saleOrderItem->grand_total = $item['grand_total'];

                        $saleOrder->items()->save($saleOrderItem);

                        $totalOrderAmount += $item['grand_total'];
                    }

                    // Apply overall discount to total if applicable
                    if ($request->quotation_id && isset($quotation) && $quotation->is_overall_discount && $quotation->discount_amount > 0) {
                        $totalOrderAmount -= $quotation->discount_amount;
                    } elseif ($request->is_overall_discount && $request->discount_amount > 0) {
                        $totalOrderAmount -= $request->discount_amount;
                    }

                    $saleOrder->update(['total_amount' => $totalOrderAmount]);
                }

                if (is_array($request->attachments) && count($request->attachments) > 0) {
                    foreach ($request->attachments as $attachment) {
                        if (isset($attachment['document']) && $attachment['document'] instanceof \Illuminate\Http\UploadedFile) {
                            // Validate file size (optional - can be added to validation rules)
                            if ($attachment['document']->getSize() > 10 * 1024 * 1024) { // 10MB limit
                                throw new \Exception('File size cannot exceed 10MB');
                            }
                            
                            $fileId = uploadMedia($attachment['document'], 'sale_order');
                            if ($fileId) {
                                $saleOrder->attachments()->create([
                                    'name' => $attachment['name'],
                                    'file_id' => $fileId,
                                    'source_id' => $saleOrder->id,
                                    'source_type' => SaleOrder::class,
                                    'attachment_for' => 'sale_order',
                                    'description' => $attachment['description'] ?? null,
                                ]);
                            } else {
                                throw new \Exception('Failed to upload file: ' . $attachment['name']);
                            }
                        }
                    }
                }

                StatusTracking::query()
                    ->create([
                        'source_id' => $saleOrder->id,
                        'source_type' => SaleOrder::class,
                        'tracking_through' => 'sale_order',
                        'status' => 'Pending',
                        'remarks' => 'Sale Order created',
                    ]);

                return $saleOrder;
            },
            'Sale Order created successfully.',
            'Sale Order creation failed.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(SaleOrder $saleOrder)
    {
        return $this->doDBTransaction(
            function () use ($saleOrder) {
                return $saleOrder->load([
                    'customer',
                    'contactPerson',
                    'salesperson',
                    'quotation',
                    'saleInvoice',
                    'quotation',
                    'items.productAssembly',
                    'items.rawProduct',
                    'items.taxCategory',
                    'attachments',
                ]);
            },
            'Sale Order retrieved successfully.',
            'Sale Order retrieval failed.'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SaleOrder $saleOrder)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, SaleOrder $saleOrder)
    {
        $request->validate([
            'order_for' => 'required|in:1,2,3',
            'quotation_id' => 'nullable|exists:quotations,id',
            'sale_invoice_id' => 'nullable|exists:sale_invoices,id',
            'batch_numbers' => 'nullable|array',
            'po_number' => 'nullable',
            'discount_amount' => 'nullable|numeric',
            'is_overall_discount' => 'nullable|boolean',
            'delivery_due_in_days' => 'nullable|integer|min:1',
            'delivery_due_date' => 'nullable|date|date_format:Y-m-d',
            'terms_conditions' => 'nullable',
            'order_date' => 'nullable|date|date_format:Y-m-d',
            'salesperson_id' => 'required|exists:users,id',
            'customer_type' => 'required|in:walk-in,existing',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'contact_person_id' => 'required_if:customer_type,existing|exists:contact_persons,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|exists:sale_order_items,id',
            'items.*.description' => 'nullable|string',
            'items.*.product_assembly_id' => 'nullable|exists:product_assemblies,id',
            'items.*.raw_product_id' => 'nullable|exists:raw_products,id',
            'items.*.capacity' => 'nullable|numeric',
            'items.*.quantity' => 'required|numeric',
            'items.*.delivered_quantity' => 'required|numeric',
            'items.*.sale_price' => 'required|numeric',
            'items.*.discount_amount' => 'nullable|numeric',
            'items.*.sub_total' => 'required|numeric',
            'items.*.tax_category_id' => 'required|exists:tax_categories,id',
            'items.*.tax_rate' => 'required|numeric',
            'items.*.tax_amount' => 'required|numeric',
            'items.*.grand_total' => 'required|numeric',
            'attachments' => 'nullable|array',
            'attachments.*.document' => 'nullable|file',
            'attachments.*.name' => 'required_with:attachments.*.document',
            'attachments.*.description' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $saleOrder) {
                $existingItemIds = $saleOrder->items()->pluck('id')->toArray();
                $receivedItemIds = collect($request->items)->pluck('id')->filter()->toArray();

                // Delete removed items
                $toDelete = array_diff($existingItemIds, $receivedItemIds);
                if (!empty($toDelete)) {
                    SaleOrderItem::destroy($toDelete);
                }

                // Update or create items and calculate total
                $totalOrderAmount = 0;
                
                foreach ($request->items as $item) {
                    // Handle ID resolution
                    $sentId = $item['product_assembly_id'] ?? null;
                    $productAssemblyId = null;
                    $formulationId = null;

                    if ($sentId) {
                        if (ProductAssembly::where('id', $sentId)->exists()) {
                            $productAssemblyId = $sentId;
                        } elseif (Formulation::where('id', $sentId)->exists()) {
                            $formulationId = $sentId;
                        }
                    }

                    $itemData = [
                        'sale_order_id' => $saleOrder->id,
                        'order_for' => $request->order_for,
                        'description' => $item['description'] ?? null,
                        'product_assembly_id' => $productAssemblyId,
                        'formulation_id' => $formulationId,
                        'raw_product_id' => $item['raw_product_id'] ?? null,
                        'capacity' => $item['capacity'] ?? null,
                        'quantity' => $item['quantity'],
                        'delivered_quantity' => $item['delivered_quantity'],
                        'sale_price' => $item['sale_price'],
                        // If overall discount is applied, set item discount to 0
                        'discount_amount' => $request->is_overall_discount ? 0 : ($item['discount_amount'] ?? 0),
                        'sub_total' => $item['sub_total'],
                        'tax_category_id' => $item['tax_category_id'],
                        'tax_rate' => $item['tax_rate'],
                        'tax_amount' => $item['tax_amount'],
                        'grand_total' => $item['grand_total'],
                    ];

                    if (!empty($item['id'])) {
                        SaleOrderItem::query()->where('id', $item['id'])->update($itemData);
                    } else {
                        $saleOrder->items()->create($itemData);
                    }

                    // Add to total order amount
                    $totalOrderAmount += $item['grand_total'];
                }

                // Apply overall discount if enabled
                if ($request->is_overall_discount && $request->discount_amount > 0) {
                    $totalOrderAmount -= $request->discount_amount;
                }

                // Update all sale order fields including total amount
                $saleOrder->update([
                    'order_for' => $request->order_for,
                    'quotation_id' => $request->quotation_id,
                    'sale_invoice_id' => $request->sale_invoice_id,
                    'batch_numbers' => $request->batch_numbers,
                    'po_number' => $request->po_number,
                    'discount_amount' => $request->discount_amount ?? 0,
                    'is_overall_discount' => (bool) $request->is_overall_discount,
                    'delivery_due_in_days' => $request->delivery_due_in_days,
                    'delivery_due_date' => $request->delivery_due_date,
                    'terms_conditions' => $request->terms_conditions,
                    'order_date' => $request->order_date,
                    'salesperson_id' => $request->salesperson_id,
                    'customer_type' => $request->customer_type,
                    'customer_name' => $request->customer_name,
                    'customer_email' => $request->customer_email,
                    'customer_phone' => $request->customer_phone,
                    'customer_trn' => $request->customer_trn,
                    'customer_address' => $request->customer_address,
                    'customer_id' => $request->customer_id,
                    'contact_person_id' => $request->contact_person_id,
                    'is_same_as_customer' => (int)((bool)$request->is_same_as_customer),
                    'received_by' => $request->received_by,
                    'delivery_country_id' => $request->delivery_country_id,
                    'delivery_state_id' => $request->delivery_state_id,
                    'delivery_city_id' => $request->delivery_city_id,
                    'delivery_address' => $request->delivery_address,
                    'delivery_zip_code' => $request->delivery_zip_code,
                    'shipping_terms' => $request->shipping_terms,
                    'shipping_method' => $request->shipping_method,
                    'delivery_date' => $request->delivery_date,
                    'total_amount' => $totalOrderAmount,
                    'no_of_revision' => DB::raw('no_of_revision + 1'),
                    'is_revised' => true,
                ]);

                // Add new attachments if any
                if (is_array($request->attachments)) {
                    foreach ($request->attachments as $attachment) {
                        if (isset($attachment['document']) && $attachment['document'] instanceof \Illuminate\Http\UploadedFile) {
                            // Check if an attachment with the same name already exists
                            $existing = $saleOrder->attachments()
                                ->where('name', $attachment['name'])
                                ->first();

                            // If exists, delete it
                            if ($existing) {
                                $existing->delete(); // Or use forceDelete() if using SoftDeletes and want permanent deletion
                            }

                            // Upload and add the new one
                            $fileId = uploadMedia($attachment['document'], 'sale_order');
                            if ($fileId) {
                                $saleOrder->attachments()->create([
                                    'name' => $attachment['name'],
                                    'file_id' => $fileId,
                                    'source_id' => $saleOrder->id,
                                    'source_type' => SaleOrder::class,
                                    'attachment_for' => 'sale_order',
                                    'description' => $attachment['description'] ?? null,
                                ]);
                            }
                        }
                    }
                }
            },
            'Sale Order updated successfully.',
            'Sale Order update failed.'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SaleOrder $saleOrder)
    {
        return $this->doDBTransaction(
            function () use ($saleOrder) {
                if ($saleOrder->trashed()) {
                    return [
                        'can_delete' => false,
                        'message' => 'This sale order has already been deleted.'
                    ];
                }
                
                if (
                    ($saleOrder->batch_numbers && count($saleOrder->batch_numbers) > 0) || 
                    $saleOrder->quotation_id || 
                    $saleOrder->sale_invoice_id
                ) {
                    return [
                        'can_delete' => false,
                        'message' => 'This sale order cannot be deleted because it is connected to Production, Quotation, or Sales Invoice.'
                    ];
                }
                
                // Delete all items associated with the sale order
                foreach ($saleOrder->items as $item) {
                    $item->delete();
                }
                // Delete all attachments associated with the sale order
                foreach ($saleOrder->attachments as $attachment) {
                    $attachment->delete();
                }
                // Finally, delete the sale order itself
                $saleOrder->delete();
                
                return [
                    'can_delete' => true,
                    'message' => 'Sale order deleted successfully.'
                ];
            },
            'Sale Order deleted successfully.',
            'Sale Order deletion failed.'
        );
    }

    /**
     * Get all sale orders that don't have a connected sale invoice
     */
    public function getOrdersWithoutInvoice()
    {
        return $this->doDBTransaction(
            function () {
                return SaleOrder::query()
                    ->whereNull('sale_invoice_id')
                    // Also check for orders not linked from sale_invoices table
                    ->whereDoesntHave('saleInvoices')
                    ->with([
                        'customer',
                        'contactPerson',
                        'salesperson',
                        'quotation',
                        'items'
                    ])
                    ->get();
            },
            'Orders without invoices retrieved successfully',
            'Failed to retrieve orders without invoices'
        );
    }

    /**
     * Get all items for a specific sale order
     */
    public function getOrderItems($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $saleOrder = SaleOrder::with([
                'customer',
                'contactPerson',
                'salesperson',
                'quotation',
                'saleInvoice',
                'statusTracking'
            ])->findOrFail($id);
            
            $items = $saleOrder->items()->with([
                'rawProduct',
                'productAssembly',
                'taxCategory'
            ])->get();
            
            return [
                'sale_order' => $saleOrder,
                'items' => $items,
                'attachments' => $saleOrder->attachments
            ];
        }, 'Sale order items retrieved successfully', 'Failed to retrieve sale order items');
    }

    /**
     * Get all sale orders that don't have a connected quotation
     */
    public function getOrdersWithoutQuotation()
    {
        return $this->doDBTransaction(
            function () {
                return SaleOrder::query()
                    ->whereNull('quotation_id')
                    ->with([
                        'customer',
                        'contactPerson',
                        'salesperson',
                        'saleInvoice',
                        'statusTracking',
                        'items'
                    ])
                    ->get();
            },
            'Orders without quotations retrieved successfully',
            'Failed to retrieve orders without quotations'
        );
    }

    /**
     * Cancel a sale order and update its status to Cancelled
     */
    public function cancel(Request $request, SaleOrder $saleOrder)
    {
        $request->validate([
            'remarks' => 'nullable|string|max:500',
        ]);

        // Check if sale order can be cancelled
        if ($saleOrder->status === 'Completed') {
            return response()->json([
                'message' => 'Cannot cancel a completed sale order'
            ], 422);
        }

        if ($saleOrder->status === 'Cancelled') {
            return response()->json([
                'message' => 'Sale order is already cancelled'
            ], 422);
        }

        // Update status to Cancelled
        $saleOrder->status = 'Cancelled';
        $saleOrder->save();

        // Log the cancellation
        $saleOrder->statusTracking()->create([
            'status' => 'Cancelled',
            'remarks' => $request->remarks ?? 'Sale order cancelled',
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Sale order cancelled successfully',
            'data' => $saleOrder
        ]);
    }
}
