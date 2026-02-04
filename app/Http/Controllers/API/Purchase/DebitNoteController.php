<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\StockMovement;
use App\Models\Purchase\DebitNote;
use App\Models\Purchase\VendorBill;
use App\Models\Warehouse\ProductStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DebitNoteController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return DebitNote::query()
                    ->with(['vendor', 'returnedBy', 'debitNoteItems', 'debitNoteVendorBill'])
                    ->get();
            },
            'Debit Note List',
            'Failed to fetch Debit Note List'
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
        // Log the complete request payload from frontend
        
        // Validate the request
        $request->validate([
            'debit_note_for' => 'integer|in:1,2,3',
            'vendor_type' => 'required|in:walk-in,existing',
            'vendor_id' => 'required_if:vendor_type,existing|exists:vendors,id',
            'vendor_name' => 'required_if:vendor_type,walk-in|string|max:255',
            'vendor_email' => 'nullable|email|max:255',
            'vendor_phone' => 'nullable|string|max:20',
            'vendor_trn' => 'nullable|string|max:50',
            'vendor_address' => 'nullable|string',
            'debit_note_date' => 'nullable|date',
            'return_type' => 'nullable|string',
            'return_by_id' => 'nullable|exists:users,id',
            'description' => 'nullable|string',
            'terms_and_conditions' => 'nullable|string',
            'debit_note_items' => 'required|array|min:1',
            'debit_note_items.*.raw_product_id' => 'required|exists:raw_products,id',
            'debit_note_items.*.returned_quantity' => 'required|numeric|min:0.01',
            'debit_note_items.*.unit_price' => 'required|numeric|min:0',
            'debit_note_items.*.discount_type' => 'nullable|string|in:fixed,percentage',
            'debit_note_items.*.discount_amount_rate' => 'nullable|numeric|min:0',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {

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

                $inventoryAccount = AccountingConfiguration::query()
                    ->where('accounting_category', 'inventory')
                    ->where('name', 'raw_material_stock_accounting_id')
                    ->first();
                if (!$inventoryAccount) {
                    throw new \Exception('Please select an account for stock.');
                }

                $retainedEarningAccount = AccountingConfiguration::query()
                    ->where('accounting_category', 'general')
                    ->where('name', 'retained_earning_account_id')
                    ->first();
                if (!$retainedEarningAccount) {
                    throw new \Exception('Retained earning account not found.');
                }

                $debitNote = new DebitNote();
                $debitNote->debit_note_code = generateCode('debit_note')['debit_note'];
                $debitNote->debit_note_for = $request->debit_note_for ?? 1;
                $debitNote->vendor_type = $request->vendor_type ?? 'existing';
                
                // Handle vendor information based on vendor_type
                if ($request->vendor_type === 'walk-in') {
                    $debitNote->vendor_name = $request->vendor_name;
                    $debitNote->vendor_email = $request->vendor_email;
                    $debitNote->vendor_phone = $request->vendor_phone;
                    $debitNote->vendor_trn = $request->vendor_trn;
                    $debitNote->vendor_address = $request->vendor_address;
                    $debitNote->vendor_id = null; // No vendor_id for walk-in
                } else {
                    $debitNote->vendor_id = $request->vendor_id;
                }
                
                $debitNote->vendor_representative_id = $request->vendor_representative_id;
                $debitNote->vendor_bill_ids = $request->vendor_bill_ids;
                $debitNote->debit_note_date = $request->debit_note_date ? Carbon::parse($request->debit_note_date)->format('Y-m-d') : date('Y-m-d');
                $debitNote->return_type = $request->return_type;
                $debitNote->returned_by = $request->return_by_id;
                $debitNote->description = $request->description;
                $debitNote->terms_and_conditions = $request->terms_and_conditions;
                $debitNote->save();

                $debitNoteItems = collect($request->debit_note_items);
                $stockValue = 0;

                $debitNoteVendorBill = [];
                foreach ($debitNoteItems as $debitNoteItem) {
                    $rawProduct = RawProduct::query()->find($debitNoteItem['raw_product_id']);
                    // Calculate discounted amounts for proper storage
                    $subTotal = $debitNoteItem['returned_quantity'] * $debitNoteItem['unit_price'];
                    $discountAmount = $debitNoteItem['discount_amount_rate'] ?? 0;
                    $totalPriceAfterDiscount = $subTotal - $discountAmount;
                    $grandTotal = $totalPriceAfterDiscount + ($debitNoteItem['tax_amount'] ?? 0);
                    
                    $itemDetail = [
                        "purchase_requisition_id" => $debitNoteItem['purchase_requisition_id'],
                        "local_purchase_order_id" => $debitNoteItem['local_purchase_order_id'],
                        "good_receive_note_id" => $debitNoteItem['good_receive_note_id'],
                        "vendor_bill_id" => $debitNoteItem['vendor_bill_id'],
                        "raw_product_id" => $debitNoteItem['raw_product_id'],
                        "unit_id" => $debitNoteItem['unit_id'],
                        "quantity" => $debitNoteItem['quantity'],
                        "returned_quantity" => $debitNoteItem['returned_quantity'],
                        "unit_price" => $debitNoteItem['unit_price'],
                        "sub_total" => $subTotal,
                        "discount_type" => $debitNoteItem['discount_type'] ?? 'fixed',
                        "discount_amount_rate" => $discountAmount,
                        "total_price" => $totalPriceAfterDiscount,
                        "tax_category_id" => $debitNoteItem['tax_category_id'],
                        "tax_rate" => $debitNoteItem['tax_rate'],
                        "tax_amount" => $debitNoteItem['tax_amount'],
                        "grand_total" => $grandTotal,
                    ];

                    $debitNote->debitNoteItems()->create($itemDetail);

                    $rawProduct = RawProduct::query()->find($debitNoteItem['raw_product_id']);
                    $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                    
                    // Calculate discounted stock value for inventory transaction
                    $discountedStockValue = $valuationPrice * $debitNoteItem['returned_quantity'];
                    
                    // Apply vendor bill's overall discount to stock value if applicable
                    if ($debitNote->vendor_type === 'existing' && isset($debitNoteItem['vendor_bill_id']) && $debitNoteItem['vendor_bill_id']) {
                        $vendorBill = VendorBill::query()->find($debitNoteItem['vendor_bill_id']);
                        
                        if ($vendorBill && $vendorBill->is_overall_discount && $vendorBill->discount_amount > 0) {
                            $vendorBillItems = $vendorBill->vendorBillItems;
                            $totalVendorBillAmount = $vendorBillItems->sum('grand_total');
                            
                            if ($totalVendorBillAmount > 0) {
                                $vendorBillItem = $vendorBillItems->where('raw_product_id', $debitNoteItem['raw_product_id'])->first();
                                
                                if ($vendorBillItem) {
                                    $itemProportion = $vendorBillItem->grand_total / $totalVendorBillAmount;
                                    $overallDiscountForItem = $vendorBill->discount_amount * $itemProportion;
                                    
                                    // Apply the discount proportionally to the stock value
                                    $discountedStockValue -= $overallDiscountForItem;
                                    
                                    Log::info('Debit Note Stock Value Discount Applied', [
                                        'debit_note_id' => $debitNote->id,
                                        'raw_product_id' => $debitNoteItem['raw_product_id'],
                                        'original_stock_value' => $valuationPrice * $debitNoteItem['returned_quantity'],
                                        'discounted_stock_value' => $discountedStockValue,
                                        'overall_discount_for_item' => $overallDiscountForItem,
                                    ]);
                                }
                            }
                        }
                    }
                    
                    $stockValue += $discountedStockValue;

                    $productStock = ProductStock::query()
                        ->where('stock_type', 'raw_product')
                        ->where('raw_product_id', $debitNoteItem['raw_product_id'])
                        ->first();
                    if($productStock) {
                        // Check if we have sufficient stock
                        if ($productStock->quantity < $debitNoteItem['returned_quantity']) {
                            throw new \Exception("Insufficient stock for raw product ID {$debitNoteItem['raw_product_id']}. Available: {$productStock->quantity}, Required: {$debitNoteItem['returned_quantity']}");
                        }
                        
                        // Subtract returned quantity from stock (debit note decreases inventory)
                        $currentStock = $productStock->quantity - $debitNoteItem['returned_quantity'];
                        $productStock->update([
                            'quantity' => $currentStock,
                            'stock_status' => $currentStock > 0 ? 'in_stock' : 'out_of_stock',
                            'no_of_revision' => $productStock->no_of_revision + 1,
                            'is_revised' => true
                        ]);
                    } else {
                        // If no stock record exists, we cannot deduct from zero
                        throw new \Exception("Insufficient stock for raw product ID {$debitNoteItem['raw_product_id']}. Cannot create debit note.");
                    }

                    // Create stock movement record for audit trail
                    StockMovement::createMovement(
                        $debitNoteItem['raw_product_id'],
                        'out',
                        $debitNoteItem['returned_quantity'],
                        'debit_note',
                        $debitNote->id,
                        "Stock returned to vendor via Debit Note #{$debitNote->debit_note_code}"
                    );

                    // Only track vendor bills for existing vendors with actual vendor bills
                    if ($debitNote->vendor_type === 'existing' && isset($debitNoteItem['vendor_bill_id']) && $debitNoteItem['vendor_bill_id']) {
                        // Get the vendor bill to check for overall discount
                        $vendorBill = VendorBill::query()->find($debitNoteItem['vendor_bill_id']);
                        
                        // Calculate base amount with item-level discount
                        $baseAmount = ($debitNoteItem['unit_price'] * $debitNoteItem['returned_quantity']) - ($debitNoteItem['discount_amount_rate'] ?? 0);
                        
                        // Apply vendor bill's overall discount proportionally if it exists
                        if ($vendorBill && $vendorBill->is_overall_discount && $vendorBill->discount_amount > 0) {
                            // Calculate the proportion of this item to the total vendor bill
                            $vendorBillItems = $vendorBill->vendorBillItems;
                            $totalVendorBillAmount = $vendorBillItems->sum('grand_total');
                            
                            if ($totalVendorBillAmount > 0) {
                                // Find the corresponding vendor bill item
                                $vendorBillItem = $vendorBillItems->where('raw_product_id', $debitNoteItem['raw_product_id'])->first();
                                
                                if ($vendorBillItem) {
                                    // Calculate the proportion of this item's original amount
                                    $itemProportion = $vendorBillItem->grand_total / $totalVendorBillAmount;
                                    
                                    // Apply the same proportion of overall discount
                                    $overallDiscountForItem = $vendorBill->discount_amount * $itemProportion;
                                    
                                    // Subtract the overall discount from the base amount
                                    $baseAmount -= $overallDiscountForItem;
                                  
                                }
                            }
                        }
                        
                        $taxAmount = $debitNoteItem['tax_amount'] ?? 0;
                        $totalAmount = $baseAmount + $taxAmount;
                        
                        // Log detailed VAT calculation for debit note items
                        Log::info('Debit Note Item VAT Calculation', [
                            'debit_note_id' => $debitNote->id,
                            'vendor_bill_id' => $debitNoteItem['vendor_bill_id'],
                            'raw_product_id' => $debitNoteItem['raw_product_id'],
                            'unit_price' => $debitNoteItem['unit_price'],
                            'returned_quantity' => $debitNoteItem['returned_quantity'],
                            'discount_amount_rate' => $debitNoteItem['discount_amount_rate'] ?? 0,
                            'calculated_base_amount' => $baseAmount,
                            'provided_tax_amount' => $taxAmount,
                            'calculated_total_amount' => $totalAmount,
                            'tax_rate' => $debitNoteItem['tax_rate'] ?? 0,
                            'calculated_tax_amount' => ($baseAmount * ($debitNoteItem['tax_rate'] ?? 0)) / 100
                        ]);
                        
                        if (isset($debitNoteVendorBill[$debitNoteItem['vendor_bill_id']])) {
                            $debitNoteVendorBill[$debitNoteItem['vendor_bill_id']]['returning_amount'] += $baseAmount;
                            $debitNoteVendorBill[$debitNoteItem['vendor_bill_id']]['tax_amount'] += $taxAmount;
                            $debitNoteVendorBill[$debitNoteItem['vendor_bill_id']]['total_amount'] += $totalAmount;
                        } else {
                            $debitNoteVendorBill[$debitNoteItem['vendor_bill_id']] = [
                                'vendor_bill_id' => $debitNoteItem['vendor_bill_id'],
                                'returning_amount' => $baseAmount,
                                'tax_amount' => $taxAmount,
                                'total_amount' => $totalAmount,
                            ];
                        }
                    }
                }

                // Log debit note accounting transaction details
                Log::info('Debit Note Accounting Transactions', [
                    'debit_note_id' => $debitNote->id,
                    'debit_note_code' => $debitNote->debit_note_code,
                    'vendor_type' => $debitNote->vendor_type,
                    'vendor_id' => $debitNote->vendor_id,
                    'debit_note_for' => $debitNote->debit_note_for,
                    'total_stock_value' => $stockValue,
                    'accounting_configurations' => [
                        'account_payable_id' => $accountPayable->account_id,
                        'vat_input_account_id' => $vatInputAccount->account_id,
                        'inventory_account_id' => $inventoryAccount->account_id,
                    ]
                ]);
                
                // Only process vendor bills if we have debit note for existing vendor with bills
                if ($debitNote->vendor_type === 'existing' && !empty($debitNoteVendorBill)) {
                    Log::info('Processing Debit Note for Existing Vendor with Bills', [
                        'debit_note_id' => $debitNote->id,
                        'vendor_bills_count' => count($debitNoteVendorBill),
                        'vendor_bill_ids' => array_keys($debitNoteVendorBill)
                    ]);
                    
                    foreach ($debitNoteVendorBill as $vendorBillId => $debitNoteVendorBillItem) {
                        $vendorBillDetail = VendorBill::query()->find($vendorBillId);
                        
                        if (!$vendorBillDetail) {
                            Log::warning('Vendor Bill not found for debit note', [
                                'debit_note_id' => $debitNote->id,
                                'vendor_bill_id' => $vendorBillId
                            ]);
                            continue; // Skip if vendor bill not found
                        }
                        
                        // Enhanced debug logging
                        Log::info('Vendor Bill Debug', [
                            'vendor_bill_id' => $vendorBillId,
                            'vendor_bill_raw_data' => $vendorBillDetail->toArray(),
                            'bill_amount_field' => $vendorBillDetail->bill_amount,
                            'all_numeric_fields' => [
                                'bill_amount' => $vendorBillDetail->bill_amount,
                                'discount_amount' => $vendorBillDetail->discount_amount,
                            ]
                        ]);
                        
                        // Calculate actual bill total from items to ensure accuracy
                        $vendorBillItems = $vendorBillDetail->vendorBillItems;
                        $calculatedBillTotal = $vendorBillItems->sum('grand_total');
                        
                        Log::info('Vendor Bill Items Debug', [
                            'vendor_bill_id' => $vendorBillId,
                            'items_count' => $vendorBillItems->count(),
                            'items_data' => $vendorBillItems->toArray(),
                            'calculated_total_from_items' => $calculatedBillTotal,
                            'stored_bill_amount' => $vendorBillDetail->bill_amount,
                        ]);
                        
                        // Use the higher value between stored bill_amount and calculated total
                        $actualBillAmount = max($vendorBillDetail->bill_amount, $calculatedBillTotal);
                        
                        // Debug logging for debit note calculation
                        Log::info('Debit Note Validation', [
                            'vendor_bill_id' => $vendorBillId,
                            'stored_bill_amount' => $vendorBillDetail->bill_amount,
                            'calculated_bill_total' => $calculatedBillTotal,
                            'actual_bill_amount_used' => $actualBillAmount,
                            'returning_base_amount' => $debitNoteVendorBillItem['returning_amount'],
                            'returning_tax_amount' => $debitNoteVendorBillItem['tax_amount'],
                            'total_returning_amount' => $debitNoteVendorBillItem['total_amount'],
                        ]);
                        
                        $totalReturningAmount = $debitNoteVendorBillItem['total_amount'] ?? ($debitNoteVendorBillItem['returning_amount'] + $debitNoteVendorBillItem['tax_amount']);
                        
                        $this->doAccountTransaction(
                            $accountPayable->account_id,
                            $accountPayable->decrease,
                            'Account payable credited via debit note for vendor bill ' . $vendorBillDetail->bill_number,
                            $totalReturningAmount,
                            'debit_note',
                            DebitNote::class,
                            $debitNote->id
                        );

                        if ($debitNoteVendorBillItem['tax_amount'] > 0) {
                            $this->doAccountTransaction(
                                $vatInputAccount->account_id,
                                $vatInputAccount->decrease,
                                'VAT Input credited via debit note for vendor bill ' . $vendorBillDetail->bill_number,
                                $debitNoteVendorBillItem['tax_amount'],
                                'debit_note',
                                DebitNote::class,
                                $debitNote->id
                            );
                        }
                        
                        if ($totalReturningAmount > $actualBillAmount) {
                            throw new \Exception('Debit note amount (' . $totalReturningAmount . ') cannot be greater than bill amount (' . $actualBillAmount . ').');
                        } else if ($totalReturningAmount == $actualBillAmount) {
                            $vendorBillDetail->status = StatusEnum::Completed->value;
                            $vendorBillDetail->save();
                        } else {
                            $vendorBillDetail->status = StatusEnum::Partial->value;
                            $vendorBillDetail->save();
                        }
                        
                        $debitNote->debitNoteVendorBill()->create([
                            'vendor_bill_id' => $vendorBillId,
                            'bill_amount' => $actualBillAmount,
                            'returning_amount' => $debitNoteVendorBillItem['returning_amount'],
                            'tax_amount' => $debitNoteVendorBillItem['tax_amount'],
                        ]);
                    }
                    
                    Log::info('Debit Note Vendor Bill Transactions Completed', [
                        'debit_note_id' => $debitNote->id,
                        'vendor_bills_processed' => count($debitNoteVendorBill)
                    ]);
                    
                } else if ($debitNote->vendor_type === 'walk-in' || $debitNote->debit_note_for == 3) { // Walk-in vendor or Miscellaneous
                    Log::info('Processing Debit Note for Walk-in Vendor or Miscellaneous', [
                        'debit_note_id' => $debitNote->id,
                        'vendor_type' => $debitNote->vendor_type,
                        'debit_note_for' => $debitNote->debit_note_for
                    ]);
                    
                    // For walk-in vendors or miscellaneous items, we don't have vendor bills
                    // Just do the account transactions without vendor bill validation
                    $totalReturningAmount = collect($debitNoteItems)->sum(function($item) {
                        return $item['returned_quantity'] * $item['unit_price'];
                    });
                    
                    $totalTaxAmount = collect($debitNoteItems)->sum('tax_amount');
                    
                    Log::info('Walk-in Vendor Debit Note Calculations', [
                        'debit_note_id' => $debitNote->id,
                        'total_returning_amount' => $totalReturningAmount,
                        'total_tax_amount' => $totalTaxAmount
                    ]);
                    
                    if ($totalReturningAmount > 0) {
                        Log::info('Creating Walk-in Vendor Accounts Payable Transaction', [
                            'debit_note_id' => $debitNote->id,
                            'account_id' => $accountPayable->account_id,
                            'transaction_type' => $accountPayable->decrease,
                            'amount' => $totalReturningAmount,
                            'description' => 'Account payable credited via debit note (walk-in vendor)'
                        ]);
                        
                        $this->doAccountTransaction(
                            $accountPayable->account_id,
                            $accountPayable->decrease,
                            'Account payable credited via debit note (walk-in vendor)',
                            $totalReturningAmount,
                            'debit_note',
                            DebitNote::class,
                            $debitNote->id
                        );
                    }

                    if ($totalTaxAmount > 0) {
                        Log::info('Creating Walk-in Vendor VAT Input Transaction', [
                            'debit_note_id' => $debitNote->id,
                            'account_id' => $vatInputAccount->account_id,
                            'transaction_type' => $vatInputAccount->decrease,
                            'amount' => $totalTaxAmount,
                            'description' => 'VAT Input credited via debit note (walk-in vendor)'
                        ]);
                        
                        $this->doAccountTransaction(
                            $vatInputAccount->account_id,
                            $vatInputAccount->decrease,
                            'VAT Input credited via debit note (walk-in vendor)',
                            $totalTaxAmount,
                            'debit_note',
                            DebitNote::class,
                            $debitNote->id
                        );
                    }
                    
                    Log::info('Walk-in Vendor Debit Note Transactions Completed', [
                        'debit_note_id' => $debitNote->id,
                        'transactions_created' => ($totalReturningAmount > 0 ? 1 : 0) + ($totalTaxAmount > 0 ? 1 : 0)
                    ]);
                }

                // Log Inventory transaction
                Log::info('Creating Debit Note Inventory Transaction', [
                    'debit_note_id' => $debitNote->id,
                    'account_id' => $inventoryAccount->account_id,
                    'transaction_type' => $inventoryAccount->decrease,
                    'amount' => $stockValue,
                    'description' => 'Raw Products returned (discounted amount)'
                ]);
                
                $this->doAccountTransaction(
                    $inventoryAccount->account_id,
                    $inventoryAccount->decrease,
                    'Raw Products returned decrement (discounted amount)',
                    $stockValue,
                    'debit_note',
                    DebitNote::class,
                    $debitNote->id
                );
                
                Log::info('Debit Note Accounting Transactions Completed', [
                    'debit_note_id' => $debitNote->id,
                    'debit_note_code' => $debitNote->debit_note_code,
                    'total_transactions_created' => 1 + // Inventory transaction always created
                        ($debitNote->vendor_type === 'existing' && !empty($debitNoteVendorBill) ? 
                            count($debitNoteVendorBill) * (1 + (collect($debitNoteVendorBill)->sum('tax_amount') > 0 ? 1 : 0)) : 
                            (($totalReturningAmount ?? 0) > 0 ? 1 : 0) + (($totalTaxAmount ?? 0) > 0 ? 1 : 0)),
                    'scenario' => $debitNote->vendor_type === 'existing' ? 'Existing vendor with bills' : 'Walk-in vendor or miscellaneous'
                ]);

                return $debitNote;
            },
            'Debit Note created successfully',
            'Debit Note creation failed. Please try again!',
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(DebitNote $debitNote)
    {
        return $this->doDBTransaction(
            function () use ($debitNote) {
                return $debitNote->load([
                    'vendor', 
                    'returnedBy', 
                    'debitNoteItems.product', 
                    'debitNoteVendorBill'
                ]);
            },
            'Debit Note details retrieved successfully',
            'Failed to retrieve Debit Note details'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DebitNote $debitNote)
    {
        return $this->doDBTransaction(
            function () use ($debitNote) {
                return $debitNote->load([
                    'vendor', 
                    'returnedBy', 
                    'debitNoteItems.product.unit', 
                    'debitNoteVendorBill'
                ]);
            },
            'Debit Note data retrieved for editing',
            'Failed to retrieve Debit Note data for editing'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, DebitNote $debitNote)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(DebitNote $debitNote)
    {
        return $this->doDBTransaction(
            function () use ($debitNote) {
                $debitNote->delete();
                return $debitNote;
            },
            'Debit Note deleted successfully',
            'Failed to delete Debit Note'
        );
    }

    /**
     * Print debit notes
     */
    public function printDebitNotes(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = DebitNote::query()
                    ->with([
                        'vendor', 
                        'returnedBy', 
                        'debitNoteItems.product', 
                        'debitNoteVendorBill'
                    ]);

                if ($request->has('debit_note_ids') && !empty($request->debit_note_ids)) {
                    $query->whereIn('id', $request->debit_note_ids);
                }

                if ($request->has('date_from') && $request->has('date_to')) {
                    $query->whereBetween('debit_note_date', [$request->date_from, $request->date_to]);
                }

                return $query->get();
            },
            'Debit Notes retrieved for printing',
            'Failed to retrieve Debit Notes for printing'
        );
    }
}
