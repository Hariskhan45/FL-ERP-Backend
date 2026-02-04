<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Production;
use App\Models\Sale\SaleOrder;
use App\Models\Sale\Quotation;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use App\Models\Warehouse\ProductStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeliveryNoteController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return DeliveryNote::query()
                ->with(['customer', 'contactPerson', 'salesman'])
                ->get();
        }, 'Delivery Note List', 'Failed to retrieve Delivery Note List');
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
            return $this->storeDeliveryNote([
                'generation_type' => 'manual',
                ...$request->all()
            ]);
        }, 'Delivery Note Created Successfully', 'Failed to create Delivery Note');
    }

    /**
     * Display the specified resource.
     */
    public function show(DeliveryNote $deliveryNote)
    {
        return $this->doDBTransaction(function () use ($deliveryNote) {
            return DeliveryNote::query()
                ->with(['customer', 'contactPerson', 'salesman', 'deliveryNoteItems'])
                ->find($deliveryNote->id);
        }, 'Delivery Note Details', 'Failed to retrieve Delivery Note Details');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DeliveryNote $deliveryNote)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, DeliveryNote $deliveryNote)
    {
        return $this->doDBTransaction(function () use ($request, $deliveryNote) {
            // Validate the request data
            $request->validate([
                'delivery_note_code' => 'required|string',
                'delivery_note_for' => 'required|in:1,2,3',
                'skip_quotation' => 'nullable|boolean',
                'generation_type' => 'required|string',
                'receipt_delivery_due_days' => 'nullable|integer',
                'delivery_due_in_days' => 'nullable|integer',
                'delivery_due_date' => 'required|date|date_format:Y-m-d',
                'customer_id' => 'nullable|exists:customers,id',
                'contact_person_id' => 'nullable|exists:contact_persons,id',
                'salesman_id' => 'nullable|exists:users,id',
                'terms_conditions' => 'nullable|string',
                'received_by' => 'nullable|string',
                'delivery_country_id' => 'nullable|exists:countries,id',
                'delivery_state_id' => 'nullable|exists:states,id',
                'delivery_city_id' => 'nullable|exists:cities,id',
                'delivery_address' => 'nullable|string',
                'delivery_zip_code' => 'nullable|string',
                'shipping_terms' => 'nullable|string',
                'shipping_method' => 'nullable|string',
                'delivery_note_items' => 'required|array|min:1',
                'delivery_note_items.*.id' => 'nullable|exists:delivery_note_items,id',
                'delivery_note_items.*.product_assembly_id' => 'nullable|exists:product_assemblies,id',
                'delivery_note_items.*.raw_product_id' => 'nullable|exists:raw_products,id',
                'delivery_note_items.*.description' => 'nullable|string',
                'delivery_note_items.*.capacity' => 'nullable|numeric',
                'delivery_note_items.*.quantity' => 'required|numeric',
                'delivery_note_items.*.delivered_quantity' => 'required|numeric',
                'delivery_note_items.*.sale_price' => 'required|numeric',
                'delivery_note_items.*.tax_category_id' => 'required|exists:tax_categories,id',
                'delivery_note_items.*.tax_rate' => 'required|numeric',
                'delivery_note_items.*.tax_amount' => 'required|numeric',
                'delivery_note_items.*.grand_total' => 'required|numeric'
            ]);

            // Update delivery note
            $deliveryNote->update([
                'delivery_note_code' => $request->delivery_note_code,
                'delivery_note_for' => $request->delivery_note_for,
                'skip_quotation' => $request->skip_quotation ?? 0,
                'generation_type' => $request->generation_type,
                'receipt_delivery_due_days' => $request->receipt_delivery_due_days ?? 1,
                'delivery_due_in_days' => $request->delivery_due_in_days ?? 1,
                'delivery_due_date' => Carbon::parse($request->delivery_due_date)->format('Y-m-d'),
                'customer_id' => $request->customer_id,
                'contact_person_id' => $request->contact_person_id,
                'salesman_id' => $request->salesman_id,
                'terms_conditions' => $request->terms_conditions,
                'received_by' => $request->received_by,
                'delivery_country_id' => $request->delivery_country_id,
                'delivery_state_id' => $request->delivery_state_id,
                'delivery_city_id' => $request->delivery_city_id,
                'delivery_address' => $request->delivery_address,
                'delivery_zip_code' => $request->delivery_zip_code,
                'shipping_terms' => $request->shipping_terms,
                'shipping_method' => $request->shipping_method,
                'no_of_revision' => DB::raw('no_of_revision + 1'),
                'is_revised' => true
            ]);

            // Process delivery note items
            $existingItemIds = $deliveryNote->deliveryNoteItems()->pluck('id')->toArray();
            $receivedItemIds = collect($request->delivery_note_items)->pluck('id')->filter()->toArray();
            
            // Delete removed items
            $toDelete = array_diff($existingItemIds, $receivedItemIds);
            if (!empty($toDelete)) {
                DeliveryNoteItem::destroy($toDelete);
            }
            
            // Update or create items
            foreach ($request->delivery_note_items as $item) {
                $itemData = [
                    'delivery_note_id' => $deliveryNote->id,
                    'product_assembly_id' => $item['product_assembly_id'] ?? null,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'capacity' => $item['capacity'] ?? 0,
                    'quantity' => $item['quantity'],
                    'delivered_quantity' => $item['delivered_quantity'],
                    'sale_price' => $item['sale_price'],
                    'tax_category_id' => $item['tax_category_id'],
                    'tax_rate' => $item['tax_rate'],
                    'tax_amount' => $item['tax_amount'],
                    'grand_total' => $item['grand_total']
                ];
                
                if (!empty($item['id'])) {
                    DeliveryNoteItem::findOrFail($item['id'])->update($itemData);
                } else {
                    $deliveryNote->deliveryNoteItems()->create($itemData);
                }
            }
            
            // Return updated delivery note with related data
            return $deliveryNote->load(['customer', 'contactPerson', 'salesman', 'deliveryNoteItems.productAssembly', 'deliveryNoteItems.rawProduct']);
        }, 'Delivery Note updated successfully', 'Failed to update Delivery Note');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DeliveryNote $deliveryNote)
    {
        //
    }

    public function pendingDeliveryNotes(Request $request)
    {
        // Validate required parameters
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'contact_person_id' => 'required|exists:contact_persons,id',
            'invoice_for' => 'required|in:1,2,3'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Using LEFT JOIN approach to exclude delivery notes that are already linked to sale invoices
            return DeliveryNote::query()
                ->select('delivery_notes.*')
                ->leftJoin('delivery_note_sale_invoices', 'delivery_notes.id', '=', 'delivery_note_sale_invoices.delivery_note_id')
                ->with(['customer', 'contactPerson', 'salesman', 'deliveryNoteItems.productAssembly', 'deliveryNoteItems.rawProduct', 'deliveryNoteItems.taxCategory'])
                ->where('delivery_notes.customer_id', $request->customer_id)
                ->where('delivery_notes.contact_person_id', $request->contact_person_id)
                ->where('delivery_notes.delivery_note_for', $request->invoice_for)
                ->whereNull('delivery_note_sale_invoices.delivery_note_id')
                // Handle global scopes manually to avoid column ambiguity
                ->withoutGlobalScope('company')
                ->withoutGlobalScope('branch')
                // Apply company and branch filters with proper table qualification
                ->where(function($query) {
                    $userRoles = auth()->user()->roles->pluck('name');
                    if (!$userRoles->contains('Super Admin')) {
                        $query->where('delivery_notes.company_id', auth()->user()->company_id);
                    }
                })
                ->where(function($query) {
                    $userRoles = auth()->user()->roles->pluck('name');
                    if (!$userRoles->contains('Super Admin')) {
                        $query->where(function ($subQuery) {
                            $subQuery->where('delivery_notes.branch_id', auth()->user()->branch_id)
                                     ->orWhere('delivery_notes.branch_id', 0);
                        });
                    }
                })
                ->orderBy('delivery_notes.delivery_due_date', 'asc')
                ->get();
        }, 'Pending Delivery Notes retrieved successfully', 'Failed to retrieve Pending Delivery Notes');
    }

    /**
     * Get pending delivery notes with additional filtering options
     * This method provides more comprehensive filtering for the frontend dropdown
     */
    public function getPendingDeliveryNotesForInvoice(Request $request)
    {
        // Validate required parameters
        $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'contact_person_id' => 'nullable|exists:contact_persons,id',
            'invoice_for' => 'required|in:1,2,3',
            'customer_name' => 'nullable|string', // For walk-in customers
            'customer_phone' => 'nullable|string', // For walk-in customers
        ]);

                 return $this->doDBTransaction(function () use ($request) {
             $query = DeliveryNote::query()
                 ->select('delivery_notes.*')
                 ->leftJoin('delivery_note_sale_invoices', 'delivery_notes.id', '=', 'delivery_note_sale_invoices.delivery_note_id')
                 ->with([
                     'customer', 
                     'contactPerson', 
                     'salesman', 
                     'deliveryNoteItems.productAssembly', 
                     'deliveryNoteItems.rawProduct', 
                     'deliveryNoteItems.taxCategory',
                     'deliveryCountry',
                     'deliveryState', 
                     'deliveryCity'
                 ])
                 ->where('delivery_notes.delivery_note_for', $request->invoice_for)
                 ->whereNull('delivery_note_sale_invoices.delivery_note_id') // Exclude already linked delivery notes
                 ->whereHas('deliveryNoteItems') // Only include delivery notes that have items
                 // Handle global scopes manually to avoid column ambiguity
                 ->withoutGlobalScope('company')
                 ->withoutGlobalScope('branch')
                 // Apply company and branch filters with proper table qualification
                 ->where(function($subQuery) {
                     $userRoles = auth()->user()->roles->pluck('name');
                     if (!$userRoles->contains('Super Admin')) {
                         $subQuery->where('delivery_notes.company_id', auth()->user()->company_id);
                     }
                 })
                 ->where(function($subQuery) {
                     $userRoles = auth()->user()->roles->pluck('name');
                     if (!$userRoles->contains('Super Admin')) {
                         $subQuery->where(function ($innerQuery) {
                             $innerQuery->where('delivery_notes.branch_id', auth()->user()->branch_id)
                                        ->orWhere('delivery_notes.branch_id', 0);
                         });
                     }
                 });

            // Filter by existing customer
            if ($request->customer_id && $request->contact_person_id) {
                $query->where('delivery_notes.customer_id', $request->customer_id)
                      ->where('delivery_notes.contact_person_id', $request->contact_person_id);
            }
            
            // Filter by walk-in customer details
            elseif ($request->customer_name || $request->customer_phone) {
                if ($request->customer_name) {
                    $query->where(function($q) use ($request) {
                        $q->where('delivery_notes.customer_name', 'like', '%' . $request->customer_name . '%')
                          ->orWhereHas('customer', function($customerQuery) use ($request) {
                              $customerQuery->where('name', 'like', '%' . $request->customer_name . '%');
                          });
                    });
                }
                
                if ($request->customer_phone) {
                    $query->where(function($q) use ($request) {
                        $q->where('delivery_notes.customer_phone', $request->customer_phone)
                          ->orWhereHas('customer', function($customerQuery) use ($request) {
                              $customerQuery->where('phone', $request->customer_phone);
                          });
                    });
                }
            }

            return $query->orderBy('delivery_notes.delivery_due_date', 'asc')
                        ->orderBy('delivery_notes.created_at', 'desc')
                        ->get();
        }, 'Pending Delivery Notes retrieved successfully', 'Failed to retrieve Pending Delivery Notes');
    }

    public function getDeliveryNoteItems(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return DeliveryNoteItem::query()
                ->with('quotation', 'deliveryNote')
                ->whereIn('delivery_note_id', $request->ids)
                ->get();
        }, 'Delivery Note Items', 'Failed to retrieve Delivery Note Items');
    }

    /**
     * Get delivery notes with remaining uninvoiced items for a specific customer
     */
    public function pendingDeliveryNoteItemsForSaleInvoice(\App\Models\Sale\Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {
            // Get delivery notes for this customer that have items remaining for invoicing
            $deliveryNotes = DeliveryNote::with([
                'deliveryNoteItems.productAssembly', 
                'deliveryNoteItems.rawProduct', 
                'deliveryNoteItems.taxCategory',
                'customer',
                'contactPerson',
                'salesman'
            ])
            ->where('customer_id', $customer->id)
            ->whereHas('deliveryNoteItems') // Only delivery notes with items
            ->get();

            $pendingDeliveryNotes = [];

            foreach ($deliveryNotes as $deliveryNote) {
                $hasUnbilledItems = false;
                $deliveryNoteData = [
                    'id' => $deliveryNote->id,
                    'delivery_note_code' => $deliveryNote->delivery_note_code,
                    'delivery_due_date' => $deliveryNote->delivery_due_date,
                    'delivery_note_for' => $deliveryNote->delivery_note_for,
                    'customer' => $deliveryNote->customer,
                    'contact_person' => $deliveryNote->contactPerson,
                    'salesman' => $deliveryNote->salesman,
                    'items' => []
                ];

                foreach ($deliveryNote->deliveryNoteItems as $item) {
                    // Calculate already invoiced quantity for this item
                    $alreadyInvoicedQty = \App\Models\Sale\SaleInvoiceItem::whereHas('saleInvoice.deliveryNoteSaleInvoices', function($query) use ($deliveryNote) {
                        $query->where('delivery_note_id', $deliveryNote->id);
                    })
                    ->where(function($query) use ($item) {
                        if ($item->product_assembly_id) {
                            $query->where('product_assembly_id', $item->product_assembly_id);
                        }
                        if ($item->raw_product_id) {
                            $query->where('raw_product_id', $item->raw_product_id);
                        }
                        if (!$item->product_assembly_id && !$item->raw_product_id && $item->description) {
                            $query->where('description', $item->description);
                        }
                    })
                    ->sum('delivered_quantity');

                    $remainingQty = $item->delivered_quantity - $alreadyInvoicedQty;

                    if ($remainingQty > 0) {
                        $hasUnbilledItems = true;
                        $deliveryNoteData['items'][] = [
                            'id' => $item->id,
                            'product_assembly_id' => $item->product_assembly_id,
                            'raw_product_id' => $item->raw_product_id,
                            'description' => $item->description,
                            'capacity' => $item->capacity,
                            'quantity' => $item->quantity,
                            'delivered_quantity' => $item->delivered_quantity,
                            'already_invoiced_quantity' => $alreadyInvoicedQty,
                            'remaining_quantity' => $remainingQty,
                            'sale_price' => $item->sale_price,
                            'tax_category_id' => $item->tax_category_id,
                            'tax_rate' => $item->tax_rate,
                            'tax_amount' => $item->tax_amount,
                            'grand_total' => $item->grand_total,
                            'product_assembly' => $item->productAssembly,
                            'raw_product' => $item->rawProduct,
                            'tax_category' => $item->taxCategory,
                        ];
                    }
                }

                if ($hasUnbilledItems) {
                    $pendingDeliveryNotes[] = $deliveryNoteData;
                }
            }

            return $pendingDeliveryNotes;
        }, 'Pending delivery note items retrieved successfully', 'Failed to retrieve pending delivery note items');
    }

    public function calculateTotal($item)
    {
        $total = 0;
        $subTotal = $item['delivered_quantity'] * $item['retail_price'];
        $taxAmount = $subTotal * ($item['tax_rate'] ?? 0) / 100;
        $total += $subTotal + $taxAmount;
        $discountAmount = $item['discount_type'] ? $item['discount_type'] === 'fixed' ? $item['discount_amount_rate'] : $subTotal * $item['discount_amount_rate'] / 100 : 0;
        $total -= $discountAmount;
        return $total;
    }

    public function printDeliveryNotes(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $deliveryNotes = DeliveryNote::query()
                ->with(['customer', 'contactPerson', 'salesman', 'createdBy', 'updatedBy', 'deliveryNoteItems.productAssembly.colorCode'])
                ->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'Delivery Note Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Delivery Note Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($deliveryNotes as $deliveryNote) {
                $this->recordActivity($deliveryNote, $message, $event);
            }
            return $deliveryNotes;
        }, 'Delivery Note List', 'Failed to retrieve Delivery Note List');
    }

    /**
     * @throws \Exception
     */
    public function storeDeliveryNote($data)
    {
        $unBilledReceivableAccount = AccountingConfiguration::query()
            ->where('accounting_category', 'sales')
            ->where('name', 'un_billed_receivable_account_id')
            ->first();
        if (!$unBilledReceivableAccount) {
            throw new \Exception('Please select an account for un billed receivable.');
        }

        $unEarnedIncomeAccount = AccountingConfiguration::query()
            ->where('accounting_category', 'sales')
            ->where('name', 'un_earned_income_account_id')
            ->first();
        if (!$unEarnedIncomeAccount) {
            throw new \Exception('Please select an account for un earned income.');
        }

        // $costOfGoodSoldAccount = AccountingConfiguration::query()
        //     ->where('accounting_category', 'sales')
        //     ->where('name', 'cost_of_good_sold_raw_material_account_id')
        //     ->first();
        // if (!$costOfGoodSoldAccount) {
        //     throw new \Exception('Please select an account for cost of goods sold (Raw Material).');
        // }

        $finishGoodAccount = AccountingConfiguration::query()
            ->where('accounting_category', 'manufacturing')
            ->where('name', 'finish_goods_account_id')
            ->first();
        if (!$finishGoodAccount) {
            throw new \Exception('Please select an account for finish goods.');
        }

        $rawMaterialAccount = AccountingConfiguration::query()
            ->where('accounting_category', 'inventory')
            ->where('name', 'raw_material_stock_accounting_id')
            ->first();
        if (!$rawMaterialAccount) {
            throw new \Exception('Please select an account for stock.');
        }

        $costOfGoodDeliveredAccount = AccountingConfiguration::query()
            ->where('accounting_category', 'sales')
            ->where('name', 'cost_of_good_sold_delivered_account_id')
            ->first();
        if (!$costOfGoodDeliveredAccount) {
            throw new \Exception('Please select an account for cost of goods sold (Delivered).');
        }

        $transactionNumber = generateTransactionNo();

        $items = collect($data['delivery_note_items']);
        $quotationDetail = Quotation::query()->find($items[0]['quotation_id']);

        $deliveryNote = new DeliveryNote();
        $deliveryNote->delivery_note_code = generateCode('delivery_note')['delivery_note'];
        $deliveryNote->skip_quotation = isset($data['skip_quotation']);
        $deliveryNote->generation_type = $data['generation_type'];
        $deliveryNote->delivery_note_for = $data['delivery_note_for'];
        $deliveryNote->receipt_delivery_due_days = $data['receipt_delivery_due_days'] ?? 1;
        $deliveryNote->delivery_due_in_days = $data['delivery_due_in_days'] ?? 1;
        $deliveryNote->delivery_due_date = Carbon::parse($data['delivery_due_date'] ?? now())->format('Y-m-d');
        $deliveryNote->customer_id = $quotationDetail->customer_id ?? null;
        $deliveryNote->contact_person_id = $quotationDetail->contact_person_id ?? null;
        $deliveryNote->salesman_id = $quotationDetail->salesman_id ?? null;
        $deliveryNote->terms_conditions = $data['terms_conditions'] ?? null;
        $deliveryNote->save();

        // Update quotation status to Completed when delivery note is created
        if ($quotationDetail) {
            $quotationDetail->status = 'Completed';
            $quotationDetail->save();
        }

        // Check and update sale order status if this delivery note is linked to a sale order
        if ($deliveryNote->sale_order_id) {
            $saleOrder = SaleOrder::find($deliveryNote->sale_order_id);
            if ($saleOrder && $saleOrder->isCompleted()) {
                $saleOrder->status = 'Completed';
                $saleOrder->save();
                
                // Log the status change
                $saleOrder->statusTracking()->create([
                    'status' => 'Completed',
                    'remarks' => 'Sale order completed - all items delivered and invoiced',
                    'created_by' => auth()->id(),
                ]);
            }
        }

        $totalAmount = 0;
        $totalWithoutVAT = 0;
        if ($data['delivery_note_for'] == 1) {
            $finishGoodCosts = [];
            foreach ($items as $item) {
                $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
                $production = Production::query()->where('batch_number', $item['batch_number'])->first();

                // Handle both product assemblies and formulations
                $formulaCost = 0;
                if ($production->productAssembly()->first()) {
                    $formulaCost = $production->productAssembly()->first()->productAssemblyItems->sum('total');
                } elseif ($production->formulation()->first()) {
                    // For formulations, get the cost from formulation items
                    $formulaCost = $production->formulation()->first()->formulationItems->sum('total');
                }
                // Default delivered_quantity to quantity if not provided or is 0
                $deliveredQty = isset($item['delivered_quantity']) && $item['delivered_quantity'] > 0
                    ? $item['delivered_quantity']
                    : $item['quantity'];

                $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->create([
                    'quotation_id' => $item['quotation_id'],
                    'product_assembly_id' => $item['product_assembly_id'],
                    'production_id' => $production->id,
                    'batch_number' => $item['batch_number'],
                    'raw_product_id' => $item['raw_product_id'],
                    'capacity' => $item['capacity'],
                    'quantity' => $item['quantity'],
                    'delivered_quantity' => $deliveredQty,
                    'sale_price' => $item['sale_price'],
                    'tax_category_id' => TaxCategory::query()->where('name', 'VAT')->first()->id,
                    'tax_rate' => TaxCategory::query()->where('name', 'VAT')->first()->rate,
                    'tax_amount' => (($deliveredQty * $item['sale_price']) * TaxCategory::query()->where('name', 'VAT')->first()->rate) / 100,
                    'grand_total' => ($deliveredQty * $item['sale_price']) + (($deliveredQty * $item['sale_price']) * TaxCategory::query()->where('name', 'VAT')->first()->rate) / 100,
                ]);

                $totalCost = (($formulaCost * $item['capacity']) + $rawProductDetail->valuated_unit_price) * $deliveredQty;

                if (isset($finishGoodCosts[$item['raw_product_id']])) {
                    $finishGoodCosts[$item['raw_product_id']]['cost'] += $totalCost;
                    $finishGoodCosts[$item['raw_product_id']]['delivered_quantity'] += $deliveredQty;
                } else {
                    $finishGoodCosts[$item['raw_product_id']] = [
                        'raw_product_id' => $item['raw_product_id'],
                        'capacity' => $item['capacity'],
                        'production' => $production,
                        'cost' => $totalCost,
                        'delivered_quantity' => $deliveredQty,
                    ];
                }

                $totalAmount += $deliveryNoteItem->grand_total;
                $totalWithoutVAT += $deliveryNoteItem->grand_total - $deliveryNoteItem->tax_amount;
            }

            // Stock reduction and COGS will be handled at Sales Invoice stage

        } elseif ($data['delivery_note_for'] == 2) {

            $rawMaterialCosts = [];
            foreach ($items as $item) {
                $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);

                // Default delivered_quantity to quantity if not provided or is 0
                $deliveredQty = isset($item['delivered_quantity']) && $item['delivered_quantity'] > 0
                    ? $item['delivered_quantity']
                    : $item['quantity'];

                $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->create([
                    'quotation_id' => $item['quotation_id'],
                    'raw_product_id' => $item['raw_product_id'],
                    'quantity' => $item['quantity'],
                    'delivered_quantity' => $deliveredQty,
                    'sale_price' => $item['sale_price'],
                    'tax_category_id' => TaxCategory::query()->where('name', 'VAT')->first()->id,
                    'tax_rate' => TaxCategory::query()->where('name', 'VAT')->first()->rate,
                    'tax_amount' => (($deliveredQty * $item['sale_price']) * TaxCategory::query()->where('name', 'VAT')->first()->rate) / 100,
                    'grand_total' => ($deliveredQty * $item['sale_price']) + (($deliveredQty * $item['sale_price']) * TaxCategory::query()->where('name', 'VAT')->first()->rate) / 100,
                ]);

                if (isset($rawMaterialCosts[$item['raw_product_id']])) {
                    $rawMaterialCosts[$item['raw_product_id']]['cost'] += $deliveredQty * $rawProductDetail->valuated_unit_price;
                    $rawMaterialCosts[$item['raw_product_id']]['delivered_quantity'] += $deliveredQty;
                } else {
                    $rawMaterialCosts[$item['raw_product_id']] = [
                        'product' => $rawProductDetail,
                        'cost' => $deliveredQty * $rawProductDetail->valuated_unit_price,
                        'delivered_quantity' => $deliveredQty,
                    ];
                }

                $totalAmount += $deliveryNoteItem->grand_total;
                $totalWithoutVAT += $deliveryNoteItem->grand_total - $deliveryNoteItem->tax_amount;
            }

            // Stock reduction and COGS will be handled at Sales Invoice stage
        } else {
            throw new \Exception('Invalid quotation type');
        }

        if ($totalAmount > 0) {
            $this->doAccountTransaction(
                $unBilledReceivableAccount->account_id,
                $unBilledReceivableAccount->increase,
                'Delivery note account debited',
                $totalWithoutVAT,
                'delivery_note',
                DeliveryNote::class,
                $deliveryNote->id,
                $transactionNumber
            );

            $this->doAccountTransaction(
                $unEarnedIncomeAccount->account_id,
                $unEarnedIncomeAccount->increase,
                'Un earned income account credit',
                $totalWithoutVAT,
                'delivery_note',
                DeliveryNote::class,
                $deliveryNote->id,
                $transactionNumber
            );
        }

        return $deliveryNote;
    }
}
