<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Enums\GenerationTypeEnum;
use App\Enums\PurchaseTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Purchase\DebitNoteItem;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\GoodReceiveNoteItem;
use App\Models\Purchase\LocalPurchaseOrder;
use App\Models\Purchase\LocalPurchaseOrderItem;
use App\Models\Purchase\PurchaseRequisition;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorBillItem;
use App\Models\Purchase\DebitNoteVendorBill;
use App\Models\Purchase\VendorRepresentative;
use App\Models\Warehouse\ProductStock;
use App\Models\Inventory\StockMovement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VendorBillController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return VendorBill::query()->with([
                'vendor', 
                'vendorPayments', 
                'goodReceiveNoteVendorBill', 
                'vendorBillItems',
                'purchaseRequisition',
                'localPurchaseOrder'
            ])->get();
        }, 'Vendor Bills Fetched', 'Vendor Bills Fetching Failed');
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
        
        if (isset($request->bill_type) && is_numeric($request->bill_type)) {
            $billTypeMap = [
                1 => 'cash',
                2 => 'credit', 
                3 => 'credit' // Assuming 3 is also credit, adjust as needed
            ];
            $request->merge(['bill_type' => $billTypeMap[$request->bill_type] ?? 'credit']);
        }

        // Map unit_price to purchase_price in items if needed
        if ($request->has('items')) {
            $items = $request->items;
            foreach ($items as $key => $item) {
                if (isset($item['unit_price']) && !isset($item['purchase_price'])) {
                    $items[$key]['purchase_price'] = $item['unit_price'];
                }
            }
            $request->merge(['items' => $items]);
        }

        // Handle good_receive_note_ids field mapping to selected_grns
        if ($request->has('good_receive_note_ids') && !$request->has('selected_grns') && !empty($request->good_receive_note_ids)) {
            $grnIds = $request->good_receive_note_ids;
            if (is_string($grnIds)) {
                $grnIds = explode(',', $grnIds);
                // Filter out empty values
                $grnIds = array_filter($grnIds, function($id) {
                    return !empty(trim($id));
                });
            }
            if (!is_array($grnIds)) {
                $grnIds = [$grnIds];
            }
            if (!empty($grnIds)) {
                $request->merge(['selected_grns' => array_map('intval', $grnIds)]);
            }
        }

        // Convert numeric boolean fields to proper booleans
        $booleanFields = ['is_overall_discount', 'is_grn_based', 'skip_stock_update', 'skip_accounting_transaction'];
        foreach ($booleanFields as $field) {
            if ($request->has($field)) {
                $request->merge([$field => filter_var($request->get($field), FILTER_VALIDATE_BOOLEAN)]);
            }
        }

        return $this->doDBTransaction(function () use ($request) {
            // Custom validation for bill_reference uniqueness
            if ($request->filled('bill_reference') && $request->filled('vendor_id')) {
                $existingBill = VendorBill::where('bill_reference', $request->bill_reference)
                    ->where('vendor_id', $request->vendor_id)
                    ->exists();
                
                if ($existingBill) {
                    throw new \Exception('Bill reference already exists for this vendor.');
                }
            }

            $request->validate([
                'bill_type' => 'required|in:cash,credit',
                'bill_date' => 'required|date|date_format:Y-m-d',
                'bill_number' => 'nullable|string',
                'bill_reference' => 'nullable|string',
                'internal_document_no' => 'nullable|string',
                'pr_number' => 'nullable|string',
                'po_number' => 'nullable|string',
                'pr_id' => 'nullable|exists:purchase_requisitions,id',
                'po_id' => 'nullable|exists:local_purchase_orders,id',
                'selected_pr' => 'nullable|array',
                'selected_lpo' => 'nullable|array',
                'currency' => 'required|string',
                'discount_amount' => 'nullable|numeric|min:0',
                'discount_type' => 'nullable|in:percentage,fixed',
                'is_overall_discount' => 'nullable|boolean',
                'shipping_method' => 'nullable|string',
                'incoterm' => 'nullable|string|in:EXW,FOB,CIF,DAP,DDP',
                'location' => 'nullable|string',
                'delivery_instructions' => 'nullable|string',
                'delivered_by' => 'nullable|string',
                'received_by' => 'nullable|string',
                'requested_by' => 'nullable|string',
                'logistics_items' => 'nullable|array',
                'logistics_items.*.description' => 'required_with:logistics_items|string|max:500',
                'logistics_items.*.quantity' => 'required_with:logistics_items|numeric|min:0.01',
                'logistics_items.*.unit_price' => 'required_with:logistics_items|numeric|min:0',
                'logistics_items.*.total_cost' => 'required_with:logistics_items|numeric|min:0',
                'logistics_total_cost' => 'nullable|numeric',
                'vendor_type' => 'required|in:new,existing',
                'vendor_name' => 'nullable|string',
                'vendor_email' => 'nullable|email',
                'vendor_phone' => 'nullable|string',
                'vendor_trn' => 'nullable|string',
                'vendor_country_id' => 'nullable|exists:countries,id',
                'vendor_state_id' => 'nullable|exists:states,id',
                'vendor_city_id' => 'nullable|exists:cities,id',
                'vendor_address' => 'nullable|string',
                'vendor_postal_code' => 'nullable|string',
                'vendor_id' => 'required_if:vendor_type,existing|exists:vendors,id',
                'vendor_representative_id' => 'nullable|exists:vendor_representatives,id',
                'terms_conditions' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.description' => 'nullable|string',
                // GRN-based validation
                'is_grn_based' => 'nullable|boolean',
                'skip_stock_update' => 'nullable|boolean',
                'skip_accounting_transaction' => 'nullable|boolean',
                'good_receive_note_ids' => 'nullable|string',
                'selected_grns' => 'nullable|array',
                'selected_grns.*' => 'exists:good_receive_notes,id',
                'items.*.grn_id' => 'nullable|exists:good_receive_notes,id',
                'items.*.good_receive_note_id' => 'nullable|exists:good_receive_notes,id',
                'items.*.product_assembly_id' => 'nullable|exists:product_assemblies,id,deleted_at,NULL',
                'items.*.raw_product_id' => 'nullable|exists:raw_products,id,deleted_at,NULL',
                'items.*.capacity' => 'nullable|numeric',
                'items.*.quantity' => 'required|numeric',
                'items.*.received_quantity' => 'required|numeric',
                'items.*.purchase_price' => 'required|numeric',
                'items.*.unit_price' => 'nullable|numeric', // Allow unit_price as well
                'items.*.discount_amount' => 'nullable|numeric|min:0',
                'items.*.sub_total' => 'required|numeric',
                'items.*.tax_category_id' => 'required|exists:tax_categories,id',
                'items.*.tax_rate' => 'required|numeric',
                'items.*.tax_amount' => 'required|numeric',
                'items.*.grand_total' => 'required|numeric',
            ]);
            
            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                Log::error('Raw material account configuration not found');
                throw new \Exception('Please select an account for stock.');
            }
            
            $unBilledPayableAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'un_billed_payable_account_id')
                ->first();
            if (!$unBilledPayableAccount) {
                Log::error('Un-billed payable account configuration not found');
                throw new \Exception('Please select an account for un billed payable.');
            }

            $accountPayable = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'payable_account_id')
                ->first();
            if (!$accountPayable) {
                Log::error('Payable account configuration not found');
                throw new \Exception('Please select an account for payable.');
            }
           
            $vatInputAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'vat_input_account_id')
                ->first();
            if (!$vatInputAccount) {
                Log::error('VAT input account configuration not found');
                throw new \Exception('Please select an account for VAT Input.');
            }

            // Handle GRN-based bill validation
            $isGrnBased = $request->is_grn_based ?? false;
            $skipStockUpdate = $request->skip_stock_update ?? false;
            $skipAccountingTransaction = $request->skip_accounting_transaction ?? false;

            if ($isGrnBased) {
                // Validate GRN ownership - ensure selected GRNs belong to the selected vendor
                if ($request->has('selected_grns')) {
                    $selectedGrns = GoodReceiveNote::query()
                        ->whereIn('id', $request->selected_grns)
                        ->where('vendor_id', $request->vendor_id)
                        ->get();
                    
                    if ($selectedGrns->count() !== count($request->selected_grns)) {
                        throw new \Exception('Some selected GRNs do not belong to the selected vendor.');
                    }
                    
                    // Validate GRN status - ensure GRNs are not already fully billed
                    foreach ($selectedGrns as $grn) {
                        if ($grn->status === 'Billed') {
                            throw new \Exception("GRN #{$grn->grn_number} is already fully billed.");
                        }
                    }
                }

                // Validate GRN item quantities - ensure billed quantities don't exceed received quantities
                foreach ($request->items as $index => $item) {
                    $grnId = $item['grn_id'] ?? $item['good_receive_note_id'] ?? null;
                    
                    if ($grnId) {
                        // Check if this GRN ID is in the selected GRNs
                        if (!in_array($grnId, $request->selected_grns)) {
                            throw new \Exception("Item references GRN ID {$grnId} which is not in selected GRNs.");
                        }
                        
                        $grnItem = GoodReceiveNoteItem::query()
                            ->where('good_receive_note_id', $grnId)
                            ->where('raw_product_id', $item['raw_product_id'])
                            ->first();
                        
                        if (!$grnItem) {
                            throw new \Exception("GRN item not found for raw product ID {$item['raw_product_id']} in GRN {$grnId}.");
                        }
                        
                        // Check already billed quantity for this GRN item
                        $alreadyBilledQty = VendorBillItem::where('grn_id', $grnId)
                            ->where('raw_product_id', $item['raw_product_id'])
                            ->sum('quantity');
                        
                        $availableQty = $grnItem->received_quantity - $alreadyBilledQty;
                        
                        if ($item['quantity'] > $availableQty) {
                            throw new \Exception("Billed quantity ({$item['quantity']}) exceeds available quantity ({$availableQty}) for GRN item. Already billed: {$alreadyBilledQty}, Received: {$grnItem->received_quantity}.");
                        }
                    }
                }
            }

            // Create the vendor bill
            $vendorBill = new VendorBill();
            $vendorBill->bill_number = $request->bill_number ?? generateCode('vendor_bill')['vendor_bill'];
            
            $vendorBill->bill_date = Carbon::parse($request->bill_date)->format('Y-m-d');
            $vendorBill->bill_reference = $request->bill_reference;
            $vendorBill->internal_document_no = $request->internal_document_no;
            $vendorBill->bill_type = $request->bill_type;
            $vendorBill->pr_number = $request->pr_number;
            $vendorBill->po_number = $request->po_number;
            $vendorBill->pr_id = $request->pr_id;
            $vendorBill->po_id = $request->po_id;
            $vendorBill->selected_pr = $request->selected_pr;
            $vendorBill->selected_lpo = $request->selected_lpo;
            $vendorBill->currency = $request->currency;
            $vendorBill->requested_by = $request->requested_by;
            $vendorBill->is_overall_discount = $request->is_overall_discount ?? false;
            $vendorBill->discount_amount = $request->discount_amount ?? 0;
            $vendorBill->payment_terms_days = $request->payment_terms_days;
            $vendorBill->location = $request->location;
            $vendorBill->received_by = $request->received_by;
            $vendorBill->delivered_by = $request->delivered_by;
            $vendorBill->shipping_method = $request->shipping_method;
            $vendorBill->delivery_instructions = $request->delivery_instructions;
            $vendorBill->incoterm = $request->incoterm;
            $vendorBill->vendor_type = $request->vendor_type;
            $vendorBill->vendor_name = $request->vendor_name;
            $vendorBill->vendor_email = $request->vendor_email;
            $vendorBill->vendor_phone = $request->vendor_phone;
            $vendorBill->vendor_trn = $request->vendor_trn;
            $vendorBill->vendor_country_id = $request->vendor_country_id;
            $vendorBill->vendor_state_id = $request->vendor_state_id;
            $vendorBill->vendor_city_id = $request->vendor_city_id;
            $vendorBill->vendor_address = $request->vendor_address;
            $vendorBill->vendor_postal_code = $request->vendor_postal_code;
            $vendorBill->due_date = $request->bill_type == 'cash' ? null : Carbon::parse($request->bill_date)->addDays($request->payment_terms_days)->format('Y-m-d');
            $vendorBill->payment_terms = $request->payment_terms_days;
            $vendorBill->vendor_id = $request->vendor_id;
            $vendorBill->vendor_representative_id = $request->vendor_representative_id;
            $vendorBill->terms_conditions = $request->terms_conditions;
            $vendorBill->status = StatusEnum::Pending->value;
            
            // Set GRN-based fields
            $vendorBill->is_grn_based = $isGrnBased;
            $vendorBill->skip_stock_update = $skipStockUpdate;
            $vendorBill->skip_accounting_transaction = $skipAccountingTransaction;
            
            $vendorBill->save();

            // Calculate totals and create items
            $totalBillAmount = 0;
            $totalBillVAT = 0;
            $totalWithoutTax = 0;

            foreach ($request->items as $index => $item) {
                $itemData = [
                    'vendor_bill_id' => $vendorBill->id,
                    'product_assembly_id' => $item['product_assembly_id'] ?? null,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'capacity' => $item['capacity'] ?? 0,
                    'quantity' => $item['quantity'] ?? 0,
                    'received_quantity' => $item['received_quantity'] ?? 0,
                    'purchase_price' => $item['purchase_price'] ?? $item['unit_price'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'sub_total' => $item['sub_total'] ?? 0,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'tax_amount' => $item['tax_amount'] ?? 0,
                    'grand_total' => $item['grand_total'] ?? 0,
                    'grn_id' => $item['grn_id'] ?? $item['good_receive_note_id'] ?? null,
                ];

                $vendorBillItem = VendorBillItem::create($itemData);

                $totalBillAmount += ($item['grand_total'] ?? 0);
                $totalBillVAT += ($item['tax_amount'] ?? 0);
                
                // Calculate proper sub_total if not provided or zero
                $calculatedSubTotal = $item['sub_total'] ?? 0;
                if ($calculatedSubTotal == 0) {
                    $calculatedSubTotal = ($item['purchase_price'] ?? $item['unit_price'] ?? 0) * ($item['quantity'] ?? 0);
                }
                
                // Update the vendor bill item with the calculated sub_total
                if ($calculatedSubTotal > 0 && ($item['sub_total'] ?? 0) == 0) {
                    $vendorBillItem->update(['sub_total' => $calculatedSubTotal]);
                }
                
                // Log detailed VAT calculation for vendor bill items
                Log::info('Vendor Bill Item VAT Calculation', [
                    'vendor_bill_id' => $vendorBill->id,
                    'item_index' => $index,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'quantity' => $item['quantity'] ?? 0,
                    'purchase_price' => $item['purchase_price'] ?? $item['unit_price'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'sub_total' => $calculatedSubTotal,
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'tax_amount' => $item['tax_amount'] ?? 0,
                    'grand_total' => $item['grand_total'] ?? 0,
                    'calculated_tax_amount' => ($calculatedSubTotal * ($item['tax_rate'] ?? 0)) / 100,
                    'running_total_bill_amount' => $totalBillAmount,
                    'running_total_bill_vat' => $totalBillVAT
                ]);
                
                // For GRN-based bills, don't subtract discount from totalWithoutTax
                // because the GRN was already created with full amount and we need to clear the full unbilled payable
                if ($isGrnBased) {
                    $totalWithoutTax += $calculatedSubTotal; // No discount subtraction for GRN-based bills
                } else {
                    $totalWithoutTax += $calculatedSubTotal - ($item['discount_amount'] ?? 0); // Apply discount for non-GRN bills
                }
            }

            // Apply overall discount if applicable
            if ($vendorBill->is_overall_discount && $vendorBill->discount_amount > 0) {
                // Validate that discount doesn't exceed total amount
                if ($vendorBill->discount_amount > $totalBillAmount) {
                    throw new \Exception("Discount amount ({$vendorBill->discount_amount}) cannot exceed total bill amount ({$totalBillAmount}).");
                }
                
                // Apply discount to total bill amount only (VAT remains unchanged)
                $totalBillAmount -= $vendorBill->discount_amount;
                
                // VAT amount should remain unchanged - overall discount doesn't affect VAT
                Log::info('Overall Discount Applied (VAT Unchanged)', [
                    'original_total_bill_amount' => $totalBillAmount + $vendorBill->discount_amount,
                    'discount_amount' => $vendorBill->discount_amount,
                    'total_bill_amount_after_discount' => $totalBillAmount,
                    'total_bill_vat' => $totalBillVAT,
                    'note' => 'VAT amount remains unchanged as overall discount does not affect VAT calculation'
                ]);
                
                // Recalculate total without tax after discount
                $totalWithoutTax = $totalBillAmount - $totalBillVAT;
                
            }

            // Update vendor bill total
            $vendorBill->update([
                'bill_amount' => $totalBillAmount,
            ]);

            // Check if we have raw products (needed for accounting logic)
            $hasRawProducts = collect($request->items)->filter(function($item) {
                return !empty($item['raw_product_id']);
            })->isNotEmpty();

            // Handle GRN-based vs regular vendor bill logic
            if ($isGrnBased) {
               // Update GRN status and conversion tracking for billed items
                $processedGrns = [];
                foreach ($request->items as $item) {
                    $grnId = $item['grn_id'] ?? $item['good_receive_note_id'] ?? null;
                    if ($grnId && !in_array($grnId, $processedGrns)) {
                        $grn = GoodReceiveNote::find($grnId);
                        if ($grn) {
                            // Update GRN conversion status using helper method
                            $this->updateGrnConversionStatus($grnId, $vendorBill->id);
                            $processedGrns[] = $grnId;
                        }
                    }
                }
                
                // Link existing GRNs with vendor bill
                if ($request->has('selected_grns')) {
                    foreach ($request->selected_grns as $grnId) {
                        $vendorBill->goodReceiveNoteVendorBill()->create([
                            'good_receive_note_id' => $grnId
                        ]);
                    }
                }
                
            } else {
                // Auto-create Good Receive Note if there are raw product items
                if ($hasRawProducts) {
                    $goodReceiveNote = new GoodReceiveNote();
                    $goodReceiveNote->grn_number = generateCode('good_receive_note')['good_receive_note'];
                    $goodReceiveNote->vendor_id = $vendorBill->vendor_id;
                    $goodReceiveNote->vendor_representative_id = $vendorBill->vendor_representative_id;
                    $goodReceiveNote->type = PurchaseTypeEnum::MATERIAL;
                    $goodReceiveNote->generation_type = GenerationTypeEnum::AUTO->value;
                    $goodReceiveNote->status = StatusEnum::Completed->value;
                    $goodReceiveNote->description = 'Auto-generated from Vendor Bill: ' . $vendorBill->bill_number;
                    $goodReceiveNote->save();

                    // Create GRN items from request items
                    foreach ($request->items as $index => $item) {
                        if (!empty($item['raw_product_id'])) {
                            $rawProduct = RawProduct::find($item['raw_product_id']);
                            $unitId = $rawProduct ? $rawProduct->unit_id : 1;
                            
                            $grnItemData = [
                                'good_receive_note_id' => $goodReceiveNote->id,
                                'raw_product_id' => $item['raw_product_id'],
                                'unit_id' => $unitId,
                                'quantity' => $item['quantity'] ?? 0,
                                'received_quantity' => $item['received_quantity'] ?? 0,
                                'unit_price' => $item['purchase_price'] ?? $item['unit_price'] ?? 0,
                                'total_price' => $item['sub_total'] ?? 0,
                                'discount_amount_rate' => $item['discount_amount'] ?? 0,
                                'sub_total' => $item['sub_total'] ?? 0,
                                'tax_category_id' => $item['tax_category_id'] ?? null,
                                'tax_rate' => $item['tax_rate'] ?? 0,
                                'tax_amount' => $item['tax_amount'] ?? 0,
                                'grand_total' => $item['grand_total'] ?? 0,
                                'description' => $item['description'] ?? null,
                                'status' => StatusEnum::Completed->value,
                            ];
                            
                            // Create GRN item and capture the instance for stock updates
                            $grnItem = GoodReceiveNoteItem::create($grnItemData);

                            // Update stock only if skip_stock_update flag is false
                            if (!$skipStockUpdate) {
                                // Maintain/adjust raw product stock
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
                                        'is_revised' => true,
                                    ]);
                                } else {
                                    ProductStock::create([
                                        'company_id'   => auth()->user()->company_id ?? null,
                                        'branch_id'    => auth()->user()->branch_id ?? null,
                                        'stock_type'   => 'raw_product',
                                        'raw_product_id' => $grnItem->raw_product_id,
                                        'unit_id'      => $grnItem->unit_id,
                                        'quantity'     => $grnItem->received_quantity,
                                        'stock_status' => 'in_stock',
                                        'no_of_revision' => 0,
                                        'is_revised'   => false,
                                    ]);
                                }

                                // Record stock movement for audit
                                StockMovement::createMovement(
                                    $grnItem->raw_product_id,
                                    'in',
                                    $grnItem->received_quantity,
                                    'grn',
                                    $goodReceiveNote->id,
                                    "Stock received via auto GRN #{$goodReceiveNote->grn_number} (Vendor Bill {$vendorBill->bill_number})"
                                );
                            }
                        }
                    }

                    // GRN-related accounting transactions (must be done for auto-created GRNs)
                    if (!$skipAccountingTransaction) {
                        
                        $this->doAccountTransaction(
                            $rawMaterialAccount->account_id,
                            $rawMaterialAccount->increase,
                            'Raw Material Stock Account debited (auto-GRN)',
                            $totalWithoutTax,
                            'good_receive_note',
                            GoodReceiveNote::class,
                            $goodReceiveNote->id
                        );

                        // Unbilled Payable Account increase (credit) - for GRN creation
                        Log::info('Creating Auto-GRN Unbilled Payable Transaction', [
                            'vendor_bill_id' => $vendorBill->id,
                            'grn_id' => $goodReceiveNote->id,
                            'account_id' => $unBilledPayableAccount->account_id,
                            'transaction_type' => $unBilledPayableAccount->increase,
                            'amount' => $totalWithoutTax,
                            'description' => 'Un-billed payable account credited (auto-GRN)'
                        ]);
                        
                        $this->doAccountTransaction(
                            $unBilledPayableAccount->account_id,
                            $unBilledPayableAccount->increase,
                            'Un-billed payable account credited (auto-GRN)',
                            $totalWithoutTax,
                            'good_receive_note',
                            GoodReceiveNote::class,
                            $goodReceiveNote->id
                        );
                        
                        Log::info('Auto-GRN Accounting Transactions Completed', [
                            'vendor_bill_id' => $vendorBill->id,
                            'grn_id' => $goodReceiveNote->id,
                            'transactions_created' => 2
                        ]);
                    } else {
                        Log::info('Skipping Auto-GRN Accounting Transactions', [
                            'vendor_bill_id' => $vendorBill->id,
                            'grn_id' => $goodReceiveNote->id,
                            'reason' => 'skip_accounting_transaction flag is true'
                        ]);
                    }

                    // Link vendor bill with good receive note
                    $vendorBill->goodReceiveNoteVendorBill()->create([
                        'good_receive_note_id' => $goodReceiveNote->id
                    ]);
                }
            }

            // Handle accounting transactions
            /*
             * ACCOUNTING FLOW EXPLANATION:
             * 
             * 1. GRN-based bills (existing GRN converted to bill):
             *    - During GRN creation: Raw Material Account (Dr), Unbilled Payable Account (Cr)
             *    - During Vendor Bill creation: Payable Account (Cr), Unbilled Payable Account (Dr), VAT Input Account (Dr)
             * 
             * 2. Non-GRN bills with raw products (auto-GRN created):
             *    - During auto-GRN creation: Raw Material Account (Dr), Unbilled Payable Account (Cr)
             *    - During Vendor Bill creation: Payable Account (Cr), Unbilled Payable Account (Dr), VAT Input Account (Dr)
             * 
             * 3. Non-GRN bills without raw products (service bills):
             *    - During Vendor Bill creation: Payable Account (Cr), Expense Account (Dr), VAT Input Account (Dr)
             */
        
            
            // For GRN-based bills, we always need accounting entries to clear unbilled payables and create proper payable entries
            // For non-GRN bills, we only create accounting entries if not skipped
            if (!$skipAccountingTransaction || $isGrnBased) {
                
                // Check if this is a GRN conversion (from convertFromGrn method)
                $isGrnConversion = $request->has('is_grn_conversion') && $request->is_grn_conversion;
                

                
                $this->doAccountTransaction(
                    $accountPayable->account_id,
                    $accountPayable->increase,
                    'Vendor Bill Account Payable credited',
                    $totalBillAmount,
                    'vendor_bill',
                    VendorBill::class,
                    $vendorBill->id
                );

                // Always create VAT Input entry if there's tax (debit with tax amount only)
                if ($totalBillVAT > 0) {
                    
                    $this->doAccountTransaction(
                        $vatInputAccount->account_id,
                        $vatInputAccount->increase,
                        'Vendor Bill VAT Input Account debited',
                        $totalBillVAT,
                        'vendor_bill',
                        VendorBill::class,
                        $vendorBill->id
                    );
                }

                // Handle different scenarios based on GRN involvement
                if ($isGrnBased || $hasRawProducts) {
                    
                    $this->doAccountTransaction(
                        $unBilledPayableAccount->account_id,
                        $unBilledPayableAccount->decrease,
                        'Un-billed payable account debited (clearing GRN payable)',
                        $totalWithoutTax,
                        'vendor_bill',
                        VendorBill::class,
                        $vendorBill->id
                    );
                    
                } else {
                    // For non-GRN bills without raw products:
                    // Need to debit some expense account (using raw material account as default)
                    Log::info('Creating Raw Material/Expense Transaction', [
                        'vendor_bill_id' => $vendorBill->id,
                        'account_id' => $rawMaterialAccount->account_id,
                        'transaction_type' => $rawMaterialAccount->increase,
                        'amount' => $totalWithoutTax,
                        'description' => 'Raw Material/Expense Account debited',
                        'scenario' => 'Non-GRN service bill'
                    ]);
                    
                    $this->doAccountTransaction(
                        $rawMaterialAccount->account_id,
                        $rawMaterialAccount->increase,
                        'Raw Material/Expense Account debited',
                        $totalWithoutTax,
                        'vendor_bill',
                        VendorBill::class,
                        $vendorBill->id
                    );
                }
                
            } else {
                Log::info('Skipping Vendor Bill Accounting Transactions', [
                    'vendor_bill_id' => $vendorBill->id,
                    'bill_number' => $vendorBill->bill_number,
                    'reason' => 'skip_accounting_transaction flag is true and not GRN-based'
                ]);
            }

            if ($vendorBill->pr_id) {
                try {
                    $purchaseRequisition = PurchaseRequisition::find($vendorBill->pr_id);
                    if ($purchaseRequisition) {
                        $purchaseRequisition->update(['status' => StatusEnum::Completed]);
                        
                        // Also update all related PurchaseRequisitionItem records to Completed
                        $purchaseRequisition->purchaseRequisitionItems()->update(['status' => StatusEnum::Completed->value]);
                        
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to update Purchase Requisition status', [
                        'vendor_bill_id' => $vendorBill->id,
                        'pr_id' => $vendorBill->pr_id,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                    // Don't fail the entire vendor bill creation if PR status update fails
                }
            }

            // Save logistics items if provided
            if ($request->has('logistics_items') && is_array($request->logistics_items)) {
                foreach ($request->logistics_items as $logisticsItem) {
                    $vendorBill->logisticsPayments()->create([
                        'description' => $logisticsItem['description'],
                        'quantity' => $logisticsItem['quantity'] ?? 1,
                        'unit_price' => $logisticsItem['unit_price'] ?? 0,
                        'total_cost' => $logisticsItem['total_cost'] ?? 0,
                    ]);
                }
                
                Log::info('Logistics Items Created for Vendor Bill', [
                    'vendor_bill_id' => $vendorBill->id,
                    'bill_number' => $vendorBill->bill_number,
                    'logistics_items_count' => count($request->logistics_items),
                    'logistics_total_cost' => $request->logistics_total_cost ?? 0
                ]);
            }

            $result = $vendorBill->load(['vendor', 'vendorBillItems', 'goodReceiveNoteVendorBill']);

            return $result;
        }, 'Vendor Bill created successfully', 'Failed to create vendor bill');
    }

    /**
     * Display the specified resource.
     */
    public function show(VendorBill $vendorBill)
    {
        return $this->doDBTransaction(function () use ($vendorBill) {
            return VendorBill::query()->with([
                'vendor', 
                'goodReceiveNoteVendorBill',
                'vendorBillItems',
                'purchaseRequisition',
                'localPurchaseOrder'
            ])->find($vendorBill->id);
        }, 'Vendor Bill Fetched', 'Vendor Bill Fetching Failed');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(VendorBill $vendorBill)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, VendorBill $vendorBill)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(VendorBill $vendorBill)
    {
        return $this->doDBTransaction(function () use ($vendorBill) {
            return $vendorBill->delete();
        }, 'Vendor Bill deleted successfully', 'Failed to delete vendor bill');
    }

    public function pendingVendorBills(Vendor $vendor)
    {
        return $this->doDBTransaction(function () use ($vendor) {
            $openingBalance = $vendor->opening_balance;
            $pendingBills = VendorBill::query()
                ->with([
                    'vendor', 
                    'vendorPayments', 
                    'goodReceiveNoteVendorBill',
                    'debitNoteVendorBill.debitNote'
                ])
                ->where('vendor_id', $vendor->id)
                ->whereIn('status', ['Pending', 'Partial'])
                ->orderBy('created_at')
                ->get();

            $vendorBills = [];

            // Add opening balance if exists
            if($openingBalance > 0) {
                $vendorBills[] = [
                    'id' => 0,
                    'bill_number' => '',
                    'bill_reference' => 'Opening Balance',
                    'bill_date' => null,
                    'due_date' => null,
                    'payment_terms' => null,
                    'original_amount' => $openingBalance,
                    'total_amount' => $openingBalance,
                    'due_amount' => $openingBalance,
                    'paid_amount' => 0,
                    'cheque_amount' => 0,
                    'cash_amount' => 0,
                    'discount_amount' => 0,
                    'debit_notes' => [],
                    'total_debit_note_amount' => 0
                ];
            }

            foreach ($pendingBills as $bill) {
                // Calculate original bill amount from GRN items
                $originalAmount = $bill->goodReceiveNoteVendorBill
                    ->flatMap(function ($vendorBill) {
                        return $vendorBill->goodReceiveNote->rawProducts;
                    })
                    ->reduce(function ($acc, $item) {
                        return $acc + $item->grand_total;
                    }, 0);

                // Calculate paid amount from vendor payments
                $paidAmount = $bill->vendorPayments->where('is_paid', 1)
                    ->reduce(function ($acc, $payment) {
                        return $acc + $payment->paid_amount;
                    }, 0);

                // Get debit notes information
                $debitNotes = $bill->debitNoteVendorBill->map(function ($debitNoteBill) {
                    $debitNote = $debitNoteBill->debitNote;
                    return [
                        'id' => $debitNote->id,
                        'debit_note_code' => $debitNote->debit_note_code ?? $debitNote->debit_note_number,
                        'returning_amount' => $debitNoteBill->returning_amount,
                        'tax_amount' => $debitNoteBill->tax_amount,
                        'total_amount' => $debitNoteBill->returning_amount + $debitNoteBill->tax_amount
                    ];
                })->toArray();

                // Calculate total debit note amount
                $totalDebitNoteAmount = collect($debitNotes)->sum('total_amount');

                // Calculate net amount after debit notes
                $netAmount = $originalAmount - $totalDebitNoteAmount;

                // Calculate remaining due amount
                $dueAmount = $netAmount - $paidAmount;

                $vendorBills[] = [
                    'id' => $bill->id,
                    'bill_number' => $bill->bill_number,
                    'bill_reference' => $bill->bill_reference,
                    'bill_date' => $bill->bill_date,
                    'due_date' => $bill->due_date,
                    'payment_terms' => $bill->payment_terms,
                    'original_amount' => $originalAmount,
                    'total_amount' => $netAmount,
                    'due_amount' => $dueAmount,
                    'paid_amount' => $paidAmount,
                    'cheque_amount' => $bill->vendorPayments->where('payment_method', 'cheque')->where('is_paid', 1)->sum('paid_amount'),
                    'cash_amount' => $bill->vendorPayments->where('payment_method', 'cash')->where('is_paid', 1)->sum('paid_amount'),
                    'discount_amount' => $bill->discount_amount,
                    'debit_notes' => $debitNotes,
                    'total_debit_note_amount' => $totalDebitNoteAmount,
                    'bill_amount' => $bill->bill_amount
                ];
            }

            return $vendorBills;
        }, 'Pending Vendor Bills', 'Failed to retrieve pending vendor bills');
    }

    public function getVendorBillByVendor(Vendor $vendor)
    {
        return $this->doDBTransaction(function () use ($vendor) {
            return VendorBill::query()
                ->with(['vendor', 'vendorPayments', 'vendorPayments', 'goodReceiveNoteVendorBill'])
                ->where('vendor_id', $vendor->id)
                ->get();
        }, 'Vendor Bills retrieved successfully', 'Failed to retrieve vendor bills');
    }

    public function getVendorBillByVendorForDebitNote(Vendor $vendor)
    {
        return $this->doDBTransaction(function () use ($vendor) {

            $vendorBills = VendorBill::with([
                'vendor',
            ])
                ->where('vendor_id', $vendor->id)
                ->latest()
                ->get();

            $itemsList = [];

            $vendorBills->map(function ($vendorBill) use (&$goodReceiveNoteItemIds, &$itemsList) {
                $goodReceiveNoteVendorBill = $vendorBill->goodReceiveNoteVendorBill()->get();
                foreach ($goodReceiveNoteVendorBill as $vendorBillGoodReceiveNote) {
                    $items = $vendorBillGoodReceiveNote->goodReceiveNote->rawProducts()->get()->toArray();

                    foreach ($items as $item) {
                        $item['vendor_bill_id'] = $vendorBill->id;
                        $item['raw_product'] = RawProduct::query()->find($item['raw_product_id']);
                        $item['unit'] = Unit::query()->find($item['unit_id']);
                        $item['tax_category'] = TaxCategory::query()->find($item['tax_category_id']);
                        $itemsList[] = $item;
                    }
                }
            });

            $debitNoteItems = DebitNoteItem::query()
                ->whereIn('good_receive_note_id', array_column($itemsList, 'good_receive_note_id'))
                ->where('vendor_bill_id', $vendorBills->pluck('id')->toArray())
                ->get();

            $i = 0;
            foreach ($itemsList as $item) {
                $totalReceivedQuantity = $item['received_quantity'];
                $totalReturnedQuantity = 0;
                foreach ($debitNoteItems as $debitNoteItem) {
                    if ($debitNoteItem->raw_product_id === $item['raw_product_id']) {
                        $totalReturnedQuantity += $debitNoteItem->returned_quantity;
                    }
                }

                $remainingQuantity = $totalReceivedQuantity - $totalReturnedQuantity;
                if ($remainingQuantity > 0) {
                    $itemsList[$i]['remaining_quantity'] = $remainingQuantity;
                } else {
                    $itemsList[$i]['remaining_quantity'] = 0;
                }
                $i++;
            }

            foreach ($vendorBills as $vendorBill) {
                $filteredItems = array_filter($itemsList, function ($item) use ($vendorBill) {
                    return $item['vendor_bill_id'] === $vendorBill->id && $item['remaining_quantity'] > 0;
                });
                $vendorBill->setAttribute('items', $filteredItems);
            }

            return $vendorBills->filter(function ($vendorBill) {
                return sizeof($vendorBill->getAttribute('items')) > 0;
            });
        }, 'Vendor Bills retrieved successfully', 'Failed to retrieve vendor bills');
    }

    public function printVendorBills(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $vendorBills = VendorBill::query()
                ->with([
                    'vendor', 
                    'goodReceiveNoteVendorBill',
                    'vendorBillItems',
                    'purchaseRequisition',
                    'localPurchaseOrder'
                ])
                ->whereIn('id', $request->ids)
                ->get();

            foreach ($vendorBills as $vendorBill) {
                $this->recordActivity($vendorBill, "Vendor Bill Printed", EventTypeEnum::PRINTED->value);
            }
            return $vendorBills;
        }, 'Vendor Bill Fetched', 'Vendor Bill Fetching Failed');
    }

    public function convertFromGrn(Request $request)
    {
        /*
         * Convert a Good Receive Note (GRN) to a Vendor Bill.
         * This method massages the incoming request so it satisfies the existing store() logic
         * which already supports GRN-based vendor bills via the `is_grn_based` flag.
         */

        // Basic validation for required top-level fields
        $request->validate([
            'grn_id'               => 'required|exists:good_receive_notes,id',
            'vendor_id'            => 'required|exists:vendors,id',
            'bill_date'            => 'required|date|date_format:Y-m-d',
            'bill_reference'       => 'required|string',
            'internal_document_no' => 'nullable|string',
            'items'                => 'required|array|min:1',
        ]);

        // Validate bill_reference uniqueness for the vendor
        $existingBill = VendorBill::where('bill_reference', $request->bill_reference)
            ->where('vendor_id', $request->vendor_id)
            ->exists();
        
        if ($existingBill) {
            return response()->json([
                'success' => false,
                'message' => 'The bill reference has already been used for this vendor.'
            ], 422);
        }

        // Ensure GRN actually belongs to the given vendor and is not already fully converted
        $grn = GoodReceiveNote::query()->findOrFail($request->grn_id);
        if ($grn->vendor_id !== (int) $request->vendor_id) {
            return response()->json([
                'success' => false,
                'message' => 'The provided GRN does not belong to the specified vendor.'
            ], 422);
        }
        if ($grn->status === 'Billed' || $grn->all_items_converted) {
            return response()->json([
                'success' => false,
                'message' => 'This GRN has already been fully converted to vendor bill(s). All items have been billed.'
            ], 422);
        }
        
        // Check if there are any items available for conversion
        $availableItems = 0;
        foreach ($grn->rawProducts as $grnItem) {
            $alreadyBilled = VendorBillItem::where('grn_id', $grn->id)
                ->where('raw_product_id', $grnItem->raw_product_id)
                ->sum('quantity');
            
            if ($alreadyBilled < $grnItem->received_quantity) {
                $availableItems++;
            }
        }
        
        if ($availableItems === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No items are available for conversion in this GRN. All items have already been billed.'
            ], 422);
        }

        /*
         |--------------------------------------------------------------------------
         | Prepare data for the existing store() method
         |--------------------------------------------------------------------------
         */
        $preparedData                   = $request->all();
        $preparedData['bill_type']      = $preparedData['bill_type'] ?? 'credit';
        $preparedData['vendor_type']    = 'existing';
        $preparedData['is_grn_based']   = true;
        $preparedData['selected_grns']  = [$request->grn_id];
        
        // For GRN conversion, we only want vendor-related transactions (not GRN-related ones)
        $preparedData['skip_accounting_transaction'] = false;
        $preparedData['is_grn_conversion'] = true; // Custom flag to identify GRN conversion

        // Handle due_date - if provided, use it; otherwise let store() calculate it
        if (isset($preparedData['due_date']) && $preparedData['due_date']) {
            // If due_date is provided, we need to calculate payment_terms_days
            $billDate = Carbon::parse($preparedData['bill_date']);
            $dueDate = Carbon::parse($preparedData['due_date']);
            $preparedData['payment_terms_days'] = $billDate->diffInDays($dueDate);
        } else {
            // If no due_date provided, use payment_terms_days to calculate it
            $preparedData['payment_terms_days'] = $preparedData['payment_terms_days'] ?? 30;
        }

        // Massage items so they comply with store() requirements
        $preparedData['items'] = array_map(function ($item) use ($request) {
            // Handle both simple item structure and full GRN item objects
            $processedItem = [
                'grn_id'            => $request->grn_id,
                'good_receive_note_id' => $request->grn_id, // for backward compatibility
                'raw_product_id'    => $item['raw_product_id'] ?? null,
                'quantity'          => $item['quantity'] ?? 0,
                'received_quantity' => $item['received_quantity'] ?? $item['quantity'] ?? 0,
                'unit_price'        => $item['unit_price'] ?? 0,
                'purchase_price'    => $item['purchase_price'] ?? $item['unit_price'] ?? 0,
                'description'       => $item['description'] ?? null,
                'tax_category_id'   => $item['tax_category_id'] ?? $item['tax_category']['id'] ?? null,
                'tax_rate'          => $item['tax_rate'] ?? $item['tax_category']['rate'] ?? 0,
                'tax_amount'        => $item['tax_amount'] ?? 0,
                'discount_amount'   => $item['discount_amount'] ?? 0,
                'sub_total'         => $item['sub_total'] ?? 0,
                'grand_total'       => $item['grand_total'] ?? 0,
            ];

            // Validate required fields
            if (!$processedItem['raw_product_id']) {
                throw new \Exception('raw_product_id is required for each item');
            }
            if (!$processedItem['quantity'] || $processedItem['quantity'] <= 0) {
                throw new \Exception('quantity must be greater than 0 for each item');
            }
            if (!$processedItem['tax_category_id']) {
                throw new \Exception('tax_category_id is required for each item');
            }

            return $processedItem;
        }, $preparedData['items']);
        
        // Re-route the modified payload through the existing store() method
        $proxyRequest = new Request($preparedData);
        return $this->store($proxyRequest);
    }

    /**
     * Validate bill reference uniqueness for a vendor
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateReference(Request $request)
    {
        $request->validate([
            'bill_reference' => 'required|string',
            'vendor_id' => 'required|exists:vendors,id',
            'exclude_bill_id' => 'nullable|exists:vendor_bills,id', // For update scenarios
        ]);

        $query = VendorBill::where('bill_reference', $request->bill_reference)
            ->where('vendor_id', $request->vendor_id);

        // Exclude current bill when updating
        if ($request->exclude_bill_id) {
            $query->where('id', '!=', $request->exclude_bill_id);
        }

        $exists = $query->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists 
                ? 'Bill reference already exists for this vendor.' 
                : 'Bill reference is available for this vendor.'
        ]);
    }

    /**
     * Update GRN conversion status and fields
     */
    private function updateGrnConversionStatus($grnId, $vendorBillId)
    {
        $grn = GoodReceiveNote::find($grnId);
        if (!$grn) {
            return false;
        }

        // Calculate if all items are fully converted
        $totalItemsFullyConverted = true;
        foreach ($grn->rawProducts as $grnItem) {
            $alreadyBilled = VendorBillItem::where('grn_id', $grnId)
                ->where('raw_product_id', $grnItem->raw_product_id)
                ->sum('quantity');
            
            if ($alreadyBilled < $grnItem->received_quantity) {
                $totalItemsFullyConverted = false;
                break;
            }
        }
        
        // Prepare update data
        $updateData = [];
        
        // Set converted_bill_id if not already set
        if (!$grn->converted_bill_id) {
            $updateData['converted_bill_id'] = $vendorBillId;
        }
        
        // Update all_items_converted status
        $updateData['all_items_converted'] = $totalItemsFullyConverted;
        
        // Update status based on conversion
        if ($totalItemsFullyConverted) {
            $updateData['status'] = 'Billed';
        } else {
            $updateData['status'] = 'Partially Billed';
        }
        
        // Apply updates
        $grn->update($updateData);
        
        Log::info('GRN Conversion Status Updated', [
            'grn_id' => $grnId,
            'vendor_bill_id' => $vendorBillId,
            'converted_bill_id' => $updateData['converted_bill_id'] ?? 'already_set',
            'all_items_converted' => $totalItemsFullyConverted,
            'status' => $updateData['status']
        ]);
        
        return $totalItemsFullyConverted;
    }

    /**
     * Convert Local Purchase Order to Vendor Bill
     */
    public function convertFromLpo(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            
            // Handle numeric bill_type conversion
            if (isset($request->bill_type) && is_numeric($request->bill_type)) {
                $billTypeMap = [
                    1 => 'cash',
                    2 => 'credit'
                ];
                $request->merge(['bill_type' => $billTypeMap[$request->bill_type] ?? 'credit']);
                Log::info('LPO Conversion: Bill type mapped from numeric to string', ['original' => $request->bill_type, 'mapped' => $billTypeMap[$request->bill_type] ?? 'credit']);
            }
            
            // Validate the request
            $validated = $request->validate([
                'local_purchase_order_id' => 'required|exists:local_purchase_orders,id',
                'vendor_id' => 'required|exists:vendors,id',
                'vendor_type' => 'required|in:existing,walk_in',
                'bill_type' => 'required|in:cash,credit',
                'bill_date' => 'required|date|date_format:Y-m-d',
                'due_date' => 'nullable|date|date_format:Y-m-d',
                'description' => 'nullable|string',
                'items' => 'required|array|min:1',
                'items.*.lpo_item_id' => 'required|exists:local_purchase_order_items,id',
                'items.*.raw_product_id' => 'required|exists:raw_products,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit_price' => 'required|numeric|min:0',
                'items.*.discount_amount' => 'nullable|numeric|min:0',
                'items.*.tax_amount' => 'required|numeric|min:0',
                'items.*.sub_total' => 'required|numeric',
                'items.*.grand_total' => 'required|numeric',
                'items.*.description' => 'nullable|string',
                // Additional fields from the frontend
                'bill_number' => 'nullable|string',
                'bill_reference' => 'required|string',
                'internal_document_no' => 'nullable|string',
                'currency_id' => 'nullable|exists:currencies,id',
                'delivered_by' => 'nullable|string',
                'delivery_instructions' => 'nullable|string',
                'discount_amount' => 'nullable|numeric|min:0',
                'is_overall_discount' => 'nullable|boolean',
                'location' => 'nullable|string',
                'received_by_id' => 'nullable|exists:users,id',
                'requested_by_id' => 'nullable|exists:users,id',
                'shipping_method' => 'nullable|string|in:air,sea,road',
                'terms_conditions' => 'nullable|string',
            ]);

            // Validate bill_reference uniqueness for the vendor
            $existingBill = VendorBill::where('bill_reference', $validated['bill_reference'])
                ->where('vendor_id', $validated['vendor_id'])
                ->exists();
            
            if ($existingBill) {
                throw new \Exception('The bill reference has already been used for this vendor.');
            }

            // Get the LPO and validate it
            $lpo = LocalPurchaseOrder::with(['vendor', 'rawMaterials'])->findOrFail($validated['local_purchase_order_id']);
            
            // Check if LPO already converted to bill
            if ($lpo->converted_bill_id) {
                throw new \Exception('This LPO has already been converted to a vendor bill.');
            }
            
            // Validate vendor matches LPO vendor
            if ($lpo->vendor_id != $validated['vendor_id']) {
                throw new \Exception('Vendor ID does not match the LPO vendor.');
            }
            
            // Validate items belong to the LPO
            $lpoItemIds = collect($validated['items'])->pluck('lpo_item_id')->toArray();
            $validLpoItems = LocalPurchaseOrderItem::where('local_purchase_order_id', $validated['local_purchase_order_id'])
                ->whereIn('id', $lpoItemIds)
                ->get();
            
            if ($validLpoItems->count() !== count($lpoItemIds)) {
                throw new \Exception('Some items do not belong to the specified Local Purchase Order.');
            }

            // Validate quantities don't exceed LPO item quantities
            foreach ($validated['items'] as $item) {
                $lpoItem = $validLpoItems->where('id', $item['lpo_item_id'])->first();
                if ($item['quantity'] > $lpoItem->quantity) {
                    throw new \Exception("Quantity ({$item['quantity']}) exceeds LPO item quantity ({$lpoItem->quantity}) for item ID {$item['lpo_item_id']}.");
                }
            }

            // Calculate payment terms days if due_date is provided
            $paymentTermsDays = null;
            if (isset($validated['due_date']) && $validated['due_date']) {
                $billDate = Carbon::parse($validated['bill_date']);
                $dueDate = Carbon::parse($validated['due_date']);
                if ($dueDate < $billDate) {
                    throw new \Exception('Due date cannot be earlier than bill date.');
                }
                $paymentTermsDays = $billDate->diffInDays($dueDate);
            }

            // Get accounting configurations
            $accountPayable = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'payable_account_id')
                ->first();
            if (!$accountPayable) {
                throw new \Exception('Please select an account for payable.');
            }

            $vatInputAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'vat_input_account_id')
                ->first();
            if (!$vatInputAccount) {
                throw new \Exception('Please select an account for VAT Input.');
            }

            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for stock.');
            }

            // Create the vendor bill
            $vendorBill = new VendorBill();
            $vendorBill->bill_number = !empty($validated['bill_number']) ? $validated['bill_number'] : generateCode('vendor_bill')['vendor_bill'];
            $vendorBill->bill_date = Carbon::parse($validated['bill_date'])->format('Y-m-d');
            $vendorBill->bill_type = $validated['bill_type'];
            $vendorBill->bill_reference = $validated['bill_reference'] ?? null;
            $vendorBill->internal_document_no = $validated['internal_document_no'] ?? null;
            $vendorBill->due_date = isset($validated['due_date']) ? Carbon::parse($validated['due_date'])->format('Y-m-d') : null;
            $vendorBill->payment_terms_days = $paymentTermsDays;
            $vendorBill->vendor_id = $validated['vendor_id'];
            $vendorBill->vendor_type = $validated['vendor_type'];
            $vendorBill->local_purchase_order_id = $validated['local_purchase_order_id'];
            $vendorBill->status = StatusEnum::Pending->value;
            //$vendorBill->description = $validated['description'] ?? "Converted from LPO #{$lpo->po_number}";
            
            // Additional fields from frontend
            $vendorBill->currency = $validated['currency_id'] ?? null;
            $vendorBill->delivered_by = $validated['delivered_by'] ?? null;
            $vendorBill->delivery_instructions = $validated['delivery_instructions'] ?? null;
            $vendorBill->is_overall_discount = $validated['is_overall_discount'] ?? false;
            $vendorBill->discount_amount = $validated['discount_amount'] ?? 0;
            $vendorBill->location = $validated['location'] ?? null;
            $vendorBill->received_by = $validated['received_by_id'] ?? null;
            $vendorBill->requested_by = $validated['requested_by_id'] ?? null;
            $vendorBill->shipping_method = $validated['shipping_method'] ?? null;
            $vendorBill->terms_conditions = $validated['terms_conditions'] ?? null;
            
            // Copy vendor details from LPO if vendor_type is existing
            if ($validated['vendor_type'] === 'existing') {
                $vendorBill->vendor_representative_id = $lpo->vendor_representative_id;
            }
            
            $vendorBill->save();

            // Calculate totals and create items
            $totalBillAmount = 0;
            $totalBillVAT = 0;
            $totalWithoutTax = 0;

            foreach ($validated['items'] as $item) {
                $lpoItem = $validLpoItems->where('id', $item['lpo_item_id'])->first();
                
                $itemData = [
                    'vendor_bill_id' => $vendorBill->id,
                    'raw_product_id' => $item['raw_product_id'],
                    'description' => $item['description'] ?? $lpoItem->description,
                    'quantity' => $item['quantity'],
                    'received_quantity' => $item['quantity'], // For LPO conversion, received = quantity
                    'purchase_price' => $item['unit_price'],
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'sub_total' => $item['sub_total'],
                    'tax_category_id' => $lpoItem->tax_category_id,
                    'tax_rate' => $lpoItem->tax_rate,
                    'tax_amount' => $item['tax_amount'],
                    'grand_total' => $item['grand_total'],
                ];

                VendorBillItem::create($itemData);

                $totalBillAmount += $item['grand_total'];
                $totalBillVAT += $item['tax_amount'];
                $totalWithoutTax += $item['sub_total'] - ($item['discount_amount'] ?? 0);
            }

            // Apply overall discount if applicable
            if ($vendorBill->is_overall_discount && $vendorBill->discount_amount > 0) {
                // Validate that discount doesn't exceed total amount
                if ($vendorBill->discount_amount > $totalBillAmount) {
                    throw new \Exception("Discount amount ({$vendorBill->discount_amount}) cannot exceed total bill amount ({$totalBillAmount}).");
                }
                
                // Apply discount to total bill amount only (VAT remains unchanged)
                $totalBillAmount -= $vendorBill->discount_amount;
                
                // VAT amount should remain unchanged - overall discount doesn't affect VAT
                Log::info('LPO Conversion: Overall Discount Applied (VAT Unchanged)', [
                    'vendor_bill_id' => $vendorBill->id,
                    'original_total_bill_amount' => $totalBillAmount + $vendorBill->discount_amount,
                    'discount_amount' => $vendorBill->discount_amount,
                    'total_bill_amount_after_discount' => $totalBillAmount,
                    'total_bill_vat' => $totalBillVAT,
                    'note' => 'VAT amount remains unchanged as overall discount does not affect VAT calculation'
                ]);
                
                // Recalculate total without tax after discount
                $totalWithoutTax = $totalBillAmount - $totalBillVAT;
            }

            // Update vendor bill total
            $vendorBill->update([
                'bill_amount' => $totalBillAmount,
            ]);

            // Log LPO conversion accounting transactions
            Log::info('LPO Conversion Accounting Transactions', [
                'vendor_bill_id' => $vendorBill->id,
                'bill_number' => $vendorBill->bill_number,
                'local_purchase_order_id' => $vendorBill->local_purchase_order_id,
                'total_bill_amount' => $totalBillAmount,
                'total_bill_vat' => $totalBillVAT,
                'total_without_tax' => $totalWithoutTax,
                'accounting_configurations' => [
                    'account_payable_id' => $accountPayable->account_id,
                    'vat_input_account_id' => $vatInputAccount->account_id,
                    'raw_material_account_id' => $rawMaterialAccount->account_id,
                ]
            ]);
            
            // Handle accounting transactions (vendor bill related only, as LPO is already done)
            // Create Accounts Payable entry
            Log::info('Creating LPO Conversion Accounts Payable Transaction', [
                'vendor_bill_id' => $vendorBill->id,
                'account_id' => $accountPayable->account_id,
                'transaction_type' => $accountPayable->increase,
                'amount' => $totalBillAmount,
                'description' => 'Vendor Bill Account Payable credited'
            ]);
            
            $this->doAccountTransaction(
                $accountPayable->account_id,
                $accountPayable->increase,
                'Vendor Bill Account Payable credited',
                $totalBillAmount,
                'vendor_bill',
                VendorBill::class,
                $vendorBill->id
            );

            // Create VAT Input entry if there's tax
            if ($totalBillVAT > 0) {
                
                $this->doAccountTransaction(
                    $vatInputAccount->account_id,
                    $vatInputAccount->increase,
                    'Vendor Bill VAT Input Account debited',
                    $totalBillVAT,
                    'vendor_bill',
                    VendorBill::class,
                    $vendorBill->id
                );
            }

            
            $this->doAccountTransaction(
                $rawMaterialAccount->account_id,
                $rawMaterialAccount->increase,
                'Raw Material Stock Account debited',
                $totalWithoutTax,
                'vendor_bill',
                VendorBill::class,
                $vendorBill->id
            );
            
            Log::info('LPO Conversion Accounting Transactions Completed', [
                'vendor_bill_id' => $vendorBill->id,
                'bill_number' => $vendorBill->bill_number,
                'total_transactions_created' => ($totalBillVAT > 0 ? 3 : 2),
                'scenario' => 'LPO converted to Vendor Bill'
            ]);

            // Update LPO to mark as converted
            $lpo->update([
                'converted_to_bill_at' => now(),
                'converted_bill_id' => $vendorBill->id,
            ]);

            $result = $vendorBill->load(['vendor', 'vendorBillItems', 'convertedFromLpo']);

            return response()->json([
                'success' => true,
                'message' => 'LPO converted to Vendor Bill successfully',
                'data' => [
                    'id' => $vendorBill->id,
                    'bill_number' => $vendorBill->bill_number,
                    'vendor_id' => $vendorBill->vendor_id,
                    'bill_date' => $vendorBill->bill_date,
                    'due_date' => $vendorBill->due_date,
                    'total_amount' => $vendorBill->bill_amount,
                    'status' => $vendorBill->status,
                    'created_at' => $vendorBill->created_at,
                    'local_purchase_order_id' => $vendorBill->local_purchase_order_id,
                    'vendor_items' => $vendorBill->vendorBillItems,
                ]
            ]);
            
        }, 'LPO converted to Vendor Bill successfully', 'Failed to convert LPO to Vendor Bill');
    }
}
