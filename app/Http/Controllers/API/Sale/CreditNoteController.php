<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Enums\PaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\General\ContactPerson;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\Production;
use App\Models\Sale\CreditNote;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerType;
use App\Models\Sale\SaleInvoice;
use App\Models\Warehouse\ProductStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Traits\AccountTransactionTrait;
use Illuminate\Support\Facades\Log;

class CreditNoteController extends BaseAPIController
{
    use AccountTransactionTrait;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return CreditNote::query()
                ->with(['customer', 'returnedBy', 'creditNoteItems', 'creditNoteSaleInvoices'])
                ->get();
        }, 'Credit notes retrieved successfully.', 'Credit notes retrieval failed.');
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
        // Log the incoming request payload
        Log::info('Credit Note Store Request', [
            'user_id' => auth()->id(),
            'request_payload' => $request->all(),
            'headers' => $request->headers->all(),
            'timestamp' => now()->toISOString()
        ]);

        // Preprocessing: handle both singular and plural sale_invoice_id formats
        if ($request->has('sale_invoice_id') && !$request->has('sale_invoice_ids')) {
            $request->merge(['sale_invoice_ids' => $request->sale_invoice_id]);
        }
        
        // Validate the request based on the type of items being returned
        $validator = Validator::make($request->all(), [
            'customer_type' => 'required|in:existing,walk-in',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'return_by_id' => 'required|exists:users,id',
            'return_type' => 'required',
            'sale_invoice_ids' => 'required',
            'credit_note_for' => 'required|in:1,2,3', // 1=Finished Goods, 2=Raw Materials, 3=Miscellaneous
            'description' => 'nullable',
            'terms_and_conditions' => 'nullable',
            'credit_note_date' => 'required|date',
            'credit_note_items' => 'required|array|min:1',
            'credit_note_items.*.sale_invoice_id' => 'required|exists:sale_invoices,id',
            'credit_note_items.*.description' => 'nullable|string',
            'credit_note_items.*.raw_product_id' => [
                Rule::requiredIf(function () use ($request) {
                    return in_array($request->credit_note_for, [1, 2]);
                }),
                'nullable',
                'exists:raw_products,id,deleted_at,NULL'
            ],
            'credit_note_items.*.product_assembly_id' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'exists:product_assemblies,id,deleted_at,NULL'
            ],
            'credit_note_items.*.batch_number' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'string'
            ],
            'credit_note_items.*.capacity' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'numeric'
            ],
            'credit_note_items.*.quantity' => 'required|numeric|min:0',
            'credit_note_items.*.returned_quantity' => 'required|numeric|min:1',
            'credit_note_items.*.retail_price' => 'required|numeric|min:0',
            'credit_note_items.*.tax_rate' => 'required|numeric|min:0',
            'credit_note_items.*.tax_amount' => 'required|numeric|min:0',
            'credit_note_items.*.tax_category_id' => 'nullable|exists:tax_categories,id',
            'credit_note_items.*.discount_type' => 'nullable|in:fixed,percentage',
            'credit_note_items.*.discount_amount_rate' => 'nullable|numeric|min:0',
            'credit_note_items.*.total_cost' => 'nullable|numeric|min:0',
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }
        
        // Validate tax amounts and total costs
        foreach ($request->credit_note_items as $index => $item) {
            // Calculate expected tax amount based on tax rate
            $expectedTaxAmount = ($item['returned_quantity'] * $item['retail_price'] * $item['tax_rate']) / 100;
            
            // Allow a small difference for floating point precision
            if (abs($expectedTaxAmount - $item['tax_amount']) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => "Tax amount for item at index $index is incorrect. Expected: $expectedTaxAmount, Got: {$item['tax_amount']}"
                ], 422);
            }
            
            // Calculate expected total cost
            $expectedTotalCost = ($item['returned_quantity'] * $item['retail_price']) + $item['tax_amount'];
            
            // Apply discount if provided
            if (isset($item['discount_type']) && isset($item['discount_amount_rate']) && $item['discount_amount_rate'] > 0) {
                if ($item['discount_type'] === 'fixed') {
                    $expectedTotalCost -= $item['discount_amount_rate'];
                } else if ($item['discount_type'] === 'percentage') {
                    $expectedTotalCost -= ($item['returned_quantity'] * $item['retail_price'] * $item['discount_amount_rate'] / 100);
                }
            }
            
            // Apply original invoice discount if provided
            if (isset($item['original_invoice_discount_amount']) && $item['original_invoice_discount_amount'] > 0) {
                // Simply subtract the discount amount as calculated by the frontend
                // The frontend should already handle the proportional calculation for overall discounts
                $expectedTotalCost -= $item['original_invoice_discount_amount'];
            }
            
            // Ensure total cost matches calculation
            if (isset($item['total_cost']) && abs($expectedTotalCost - $item['total_cost']) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => "Total cost for item at index $index is incorrect. Expected: $expectedTotalCost, Got: {$item['total_cost']}"
                ], 422);
            }
        }
        
        // Custom validation to ensure returned quantities don't exceed available quantities
        $itemsWithQuantityInfo = [];
        foreach ($request->credit_note_items as $index => $item) {
            // Get the original invoice item
            $saleInvoice = SaleInvoice::with([
                'saleInvoiceItems' => function ($q) use ($item) {
                    if (isset($item['product_assembly_id'])) {
                        $q->where('product_assembly_id', $item['product_assembly_id']);
                    }
                    if (isset($item['raw_product_id'])) {
                        $q->where('raw_product_id', $item['raw_product_id']);
                    }
                    if (isset($item['description'])) {
                        $q->where('description', $item['description']);
                    }
                },
                'creditNoteSaleInvoice.creditNote.creditNoteItems'
            ])->find($item['sale_invoice_id']);
            
            if (!$saleInvoice) {
                return response()->json([
                    'success' => false,
                    'message' => "Sale invoice not found for item at index $index"
                ], 404);
            }
            
            // For miscellaneous items (credit_note_for=3), we need a different approach
            if ($request->credit_note_for == 3) {
                // For miscellaneous items, we match by description
                $originalItems = $saleInvoice->saleInvoiceItems;
                if (isset($item['description'])) {
                    $originalItems = $originalItems->where('description', $item['description']);
                }
                
                if ($originalItems->isEmpty()) {
                    return response()->json([
                        'success' => false,
                        'message' => "No matching item found in invoice for item at index $index"
                    ], 422);
                }
                
                $originalItem = $originalItems->first();
                $totalDeliveredQuantity = $originalItem->delivered_quantity;
                
                // Calculate how much has already been returned for this item
                $totalReturnedQuantity = 0;
                if ($saleInvoice->creditNoteSaleInvoice) {
                    foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                        if ($creditNoteLink->creditNote) {
                            foreach ($creditNoteLink->creditNote->creditNoteItems as $returnedItem) {
                                if (
                                    ($returnedItem->description == $item['description']) ||
                                    ($returnedItem->raw_product_id == $item['raw_product_id']) ||
                                    ($returnedItem->product_assembly_id == $item['product_assembly_id'])
                                ) {
                                    $totalReturnedQuantity += $returnedItem->returned_quantity;
                                }
                            }
                        }
                    }
                }
                
                $availableToReturn = $totalDeliveredQuantity - $totalReturnedQuantity;
                
                if ($item['returned_quantity'] > $availableToReturn) {
                    return response()->json([
                        'success' => false,
                        'message' => "Cannot return more than available quantity for item at index $index. Available: $availableToReturn, Requested: {$item['returned_quantity']}"
                    ], 422);
                }
                
                // Store the available quantity for later use
                $itemWithQuantity = $item;
                $itemWithQuantity['available_quantity'] = $totalDeliveredQuantity;
                $itemWithQuantity['already_returned_quantity'] = $totalReturnedQuantity;
                $itemWithQuantity['remaining_quantity'] = $availableToReturn - $item['returned_quantity'];
                $itemsWithQuantityInfo[] = $itemWithQuantity;
            } else {
                // For regular items, match by product_assembly_id or raw_product_id
                $originalItems = $saleInvoice->saleInvoiceItems;
                
                if (isset($item['product_assembly_id'])) {
                    $originalItems = $originalItems->where('product_assembly_id', $item['product_assembly_id']);
                }
                
                if (isset($item['raw_product_id'])) {
                    $originalItems = $originalItems->where('raw_product_id', $item['raw_product_id']);
                }
                
                if ($originalItems->isEmpty()) {
                    return response()->json([
                        'success' => false,
                        'message' => "No matching item found in invoice for item at index $index"
                    ], 422);
                }
                
                $originalItem = $originalItems->first();
                $totalDeliveredQuantity = $originalItem->delivered_quantity;
                
                // Calculate how much has already been returned for this item
                $totalReturnedQuantity = 0;
                if ($saleInvoice->creditNoteSaleInvoice) {
                    foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                        if ($creditNoteLink->creditNote) {
                            foreach ($creditNoteLink->creditNote->creditNoteItems as $returnedItem) {
                                if (
                                    (isset($item['product_assembly_id']) && $returnedItem->product_assembly_id == $item['product_assembly_id']) ||
                                    (isset($item['raw_product_id']) && $returnedItem->raw_product_id == $item['raw_product_id'])
                                ) {
                                    $totalReturnedQuantity += $returnedItem->returned_quantity;
                                }
                            }
                        }
                    }
                }
                
                $availableToReturn = $totalDeliveredQuantity - $totalReturnedQuantity;
                
                if ($item['returned_quantity'] > $availableToReturn) {
                    return response()->json([
                        'success' => false,
                        'message' => "Cannot return more than available quantity for item at index $index. Available: $availableToReturn, Requested: {$item['returned_quantity']}"
                    ], 422);
                }
                
                // Store the available quantity for later use
                $itemWithQuantity = $item;
                $itemWithQuantity['available_quantity'] = $totalDeliveredQuantity;
                $itemWithQuantity['already_returned_quantity'] = $totalReturnedQuantity;
                $itemWithQuantity['remaining_quantity'] = $availableToReturn - $item['returned_quantity'];
                $itemsWithQuantityInfo[] = $itemWithQuantity;
            }
        }

        // Pass the $itemsWithQuantityInfo to the closure
        $itemsWithQuantityInfo = collect($itemsWithQuantityInfo);
 
        return $this->doDBTransaction(function () use ($request, $itemsWithQuantityInfo) {
            // Log the start of credit note creation transaction
            Log::info('Credit Note Creation Transaction Started', [
                'user_id' => auth()->id(),
                'items_with_quantity_info' => $itemsWithQuantityInfo->toArray(),
                'timestamp' => now()->toISOString()
            ]);

            $fillingAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'manufacturing')
                ->where('name', 'finish_goods_account_id')
                ->first();
            if (!$fillingAccount) {
                throw new \Exception('Please select an account for finished goods.');
            }

            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for raw material stock.');
            }

            $accountPayable = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'payable_account_id')
                ->first();
            if (!$accountPayable) {
                throw new \Exception('Please select an account for account payable.');
            }

            $accountReceivable = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->first();
            if (!$accountReceivable) {
                throw new \Exception('Please select an account for account receivable.');
            }

            $vatOutputAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'vat_output_account_id')
                ->first();
            if (!$vatOutputAccount) {
                throw new \Exception('Please select an account for vat output.');
            }

            $costOfGoodSoldAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_raw_material_account_id')
                ->first();
            if (!$costOfGoodSoldAccount) {
                throw new \Exception('Please select an account for cost of goods sold (Raw Material).');
            }

            $incomeFromSaleAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'sale_income_account_id')
                ->first();
            if (!$incomeFromSaleAccount) {
                throw new \Exception('Please select an account for income from sale.');
            }

            $unBilledReceivableAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'un_billed_receivable_account_id')
                ->first();
            if (!$unBilledReceivableAccount) {
                throw new \Exception('Please select an account for unbilled receivable.');
            }

            $unEarnedIncomeAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'un_earned_income_account_id')
                ->first();
            if (!$unEarnedIncomeAccount) {
                throw new \Exception('Please select an account for un earned income.');
            }

            // Creating credit note
            $creditNote = new CreditNote();
            $creditNote->credit_note_code = $request->credit_note_code ?? generateCode('credit_note')['credit_note'];
            
            // Log credit note creation
            Log::info('Credit Note Created', [
                'credit_note_code' => $creditNote->credit_note_code,
                'customer_type' => $request->customer_type,
                'customer_id' => $request->customer_id ?? null,
                'return_by_id' => $request->return_by_id,
                'credit_note_for' => $request->credit_note_for,
                'timestamp' => now()->toISOString()
            ]);
            $creditNote->customer_type = $request->customer_type;
            
            if ($request->customer_type === 'existing') {
                $creditNote->customer_id = $request->customer_id;
            } else {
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
                    $creditNote->customer_id = $existingCustomer->id;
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
                    
                    // Create a contact person for the walk-in customer
                    $contactPerson = new ContactPerson([
                        'relation_id' => $customer->id,
                        'relation_type' => 2, // 2 = customer
                        'is_active' => 1,
                        'name' => $request->customer_name,
                        'phone' => $request->customer_phone,
                        'email' => $request->customer_email ?? '',
                    ]);
                    $contactPerson->save();
                    
                    $creditNote->customer_id = $customer->id;
                }
                
                // For walk-in customers
                $creditNote->customer_name = $request->customer_name;
                $creditNote->customer_email = $request->customer_email;
                $creditNote->customer_phone = $request->customer_phone;
                $creditNote->customer_trn = $request->customer_trn;
                $creditNote->customer_address = $request->customer_address;
            }
            
            $creditNote->returned_by = $request->return_by_id;
            $creditNote->return_type = $request->return_type;
            $creditNote->sale_invoice_ids = json_encode($request->sale_invoice_ids);
            $creditNote->credit_note_for = $request->credit_note_for;
            $creditNote->description = $request->description;
            $creditNote->terms_and_conditions = $request->terms_and_conditions;
            $creditNote->credit_note_date = $request->credit_note_date ? date('Y-m-d', strtotime($request->credit_note_date)) : now();
            $creditNote->save();

            $items = $itemsWithQuantityInfo;
            $invoiceDetails = [];
            $costOfGoodSold = 0;
            $returnedCost = 0;
            $remainingQuantities = [];
            
            foreach ($items as $item) {
                // Ensure tax_rate and total_cost are calculated correctly
                $tax_rate = $item['tax_rate'] ?? 0;
                $returned_quantity = $item['returned_quantity'];
                $retail_price = $item['retail_price'];
                $tax_amount = $item['tax_amount'] ?? (($returned_quantity * $retail_price * $tax_rate) / 100);
                
                // Calculate total cost
                $total_cost = ($returned_quantity * $retail_price) + $tax_amount;
                
                // Apply discount if provided
                if (isset($item['discount_type']) && isset($item['discount_amount_rate']) && $item['discount_amount_rate'] > 0) {
                    if ($item['discount_type'] === 'fixed') {
                        $total_cost -= $item['discount_amount_rate'];
                    } else if ($item['discount_type'] === 'percentage') {
                        $total_cost -= ($returned_quantity * $retail_price * $item['discount_amount_rate'] / 100);
                    }
                }
                
                // Create the credit note item with different handling based on type
                $creditNoteItemData = [
                    'sale_invoice_id' => $item['sale_invoice_id'],
                    'description' => $item['description'] ?? null,
                    'quantity' => $item['quantity'],
                    'returned_quantity' => $returned_quantity,
                    'retail_price' => $retail_price,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                    'tax_rate' => $tax_rate,
                    'tax_amount' => $tax_amount,
                    'discount_type' => $item['discount_type'] ?? 'fixed',
                    'discount_amount_rate' => $item['discount_amount_rate'] ?? 0,
                    'total_cost' => $item['total_cost'] ?? $total_cost,
                ];
                
                // Add product-specific fields based on credit_note_for type
                if ($request->credit_note_for != 3) { // Not miscellaneous
                    $creditNoteItemData['raw_product_id'] = $item['raw_product_id'];
                    
                    if ($request->credit_note_for == 1) { // Finished goods
                        $creditNoteItemData['product_assembly_id'] = $item['product_assembly_id'];
                        $creditNoteItemData['batch_number'] = $item['batch_number'];
                        $creditNoteItemData['capacity'] = $item['capacity'];
                    }
                }
                
                $creditNoteItem = $creditNote->creditNoteItems()->create($creditNoteItemData);
                
                $saleInvoice = SaleInvoice::query()->find($item['sale_invoice_id']);
                $invoiceReceivedPayment = $saleInvoice->customerPayments ? 
                    $saleInvoice->customerPayments->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])->sum('received_amount') : 0;
                
                // Store remaining quantity information for response
                $remainingQuantities[] = [
                    'credit_note_item_id' => $creditNoteItem->id,
                    'available_quantity' => $item['available_quantity'] ?? 0,
                    'already_returned_quantity' => $item['already_returned_quantity'] ?? 0,
                    'returned_quantity' => $returned_quantity,
                    'remaining_quantity' => $item['remaining_quantity'] ?? 0
                ];
                
                // Track invoice details for accounting
                if (isset($invoiceDetails[$saleInvoice->id])) {
                    $invoiceDetails[$saleInvoice->id]['quantity'] += $item['quantity'];
                    $invoiceDetails[$saleInvoice->id]['returned_quantity_amount'] += ($returned_quantity * $retail_price);
                    $invoiceDetails[$saleInvoice->id]['returned_quantity'] += $returned_quantity;
                    $invoiceDetails[$saleInvoice->id]['tax_amount'] += $tax_amount;
                } else {
                    $invoiceDetails[$saleInvoice->id] = [
                        'sale_invoice_id' => $saleInvoice->id,
                        'quantity' => $item['quantity'],
                        'sale_invoice_amount' => $saleInvoice->total_amount,
                        'returned_quantity_amount' => $returned_quantity * $retail_price,
                        'received_amount' => $invoiceReceivedPayment,
                        'remaining_amount' => $saleInvoice->total_amount - $invoiceReceivedPayment,
                        'returned_quantity' => $returned_quantity,
                        'tax_amount' => $tax_amount,
                        'status' => $saleInvoice->status,
                    ];
                }

                // Restore stock for returned item
                $this->restoreStockForCreditNote($item, $returned_quantity, $request->credit_note_for);
                
                // Calculate cost of goods sold for accounting
                if ($request->credit_note_for == 1) { // Finished goods
                    $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
                    $production = Production::query()->where('batch_number', $item['batch_number'])->first();
                    
                    if (!$production) {
                        throw new \Exception("Production record not found for batch number {$item['batch_number']}");
                    }
                    
                    $productAssemblyItems = $production->productAssembly->productAssemblyItems()
                        ->where('lab_reference', $production->lab_reference)
                        ->get();
                    
                    $formulaCost = $productAssemblyItems->sum('total');
                    $valuationPrice = getValuatedUnitPrice($rawProductDetail->id, 'opening_price');
                    $totalCost = ($formulaCost * $item['capacity']) + ($valuationPrice * $returned_quantity);
                    $costOfGoodSold += $totalCost;
                } 
                else if ($request->credit_note_for == 2) { // Raw materials
                    $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
                    $valuationPrice = getValuatedUnitPrice($rawProductDetail->id, 'opening_price');
                    $totalCost = $valuationPrice * $returned_quantity;
                    $costOfGoodSold += $totalCost;
                }
                else if ($request->credit_note_for == 3) { // Miscellaneous
                    // For miscellaneous items, use the retail price as the cost
                    $totalCost = $retail_price * $returned_quantity;
                    $costOfGoodSold += $totalCost;
                }

                // Determine which inventory account to use based on credit_note_for
                $inventoryAccount = null;
                $accountName = '';
                
                if ($request->credit_note_for == 1) { // Finished goods
                    $inventoryAccount = $fillingAccount;
                    $accountName = 'Finished goods';
                } else if ($request->credit_note_for == 2) { // Raw materials
                    $inventoryAccount = $rawMaterialAccount;
                    $accountName = 'Raw material';
                } else { // Miscellaneous - use finished goods as fallback
                    $inventoryAccount = $fillingAccount;
                    $accountName = 'Finished goods';
                }

                // Log accounting transaction for stock return
                Log::info('Credit Note Stock Return Transaction', [
                    'credit_note_id' => $creditNote->id,
                    'credit_note_code' => $creditNote->credit_note_code,
                    'account_id' => $inventoryAccount->account_id,
                    'transaction_type' => 'stock_return',
                    'amount' => $totalCost,
                    'item_details' => [
                        'raw_product_id' => $item['raw_product_id'] ?? null,
                        'product_assembly_id' => $item['product_assembly_id'] ?? null,
                        'returned_quantity' => $returned_quantity,
                        'credit_note_for' => $request->credit_note_for,
                        'account_type' => $accountName
                    ],
                    'timestamp' => now()->toISOString()
                ]);

                // Debit the appropriate inventory account (increase stock asset)
                $this->doAccountTransaction(
                    $inventoryAccount->account_id,
                    $inventoryAccount->increase,
                    $accountName . ' inventory debited via credit note',
                    $totalCost,
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );
            }

            // Log cost of goods sold transaction
            Log::info('Credit Note Cost of Goods Sold Transaction', [
                'credit_note_id' => $creditNote->id,
                'credit_note_code' => $creditNote->credit_note_code,
                'account_id' => $costOfGoodSoldAccount->account_id,
                'transaction_type' => 'cost_of_goods_sold',
                'amount' => $costOfGoodSold,
                'total_cost_of_goods_sold' => $costOfGoodSold,
                'timestamp' => now()->toISOString()
            ]);

            $this->doAccountTransaction(
                $costOfGoodSoldAccount->account_id,
                $costOfGoodSoldAccount->decrease,
                'Cost of goods sold credited via credit note',
                $costOfGoodSold,
                'credit_note',
                CreditNote::class,
                $creditNote->id,
            );

            foreach ($invoiceDetails as $invoiceDetail) {
                $saleInvoice = SaleInvoice::query()->find($invoiceDetail['sale_invoice_id']);
                $data = [
                    'sale_invoice_id' => $invoiceDetail['sale_invoice_id'],
                    'invoice_amount' => $invoiceDetail['sale_invoice_amount'],
                    'returning_amount' => $invoiceDetail['returned_quantity_amount'],
                    'tax_amount' => $invoiceDetail['tax_amount'],
                ];

                // Log income from sale transaction
                Log::info('Credit Note Income from Sale Transaction', [
                    'credit_note_id' => $creditNote->id,
                    'credit_note_code' => $creditNote->credit_note_code,
                    'sale_invoice_id' => $invoiceDetail['sale_invoice_id'],
                    'account_id' => $incomeFromSaleAccount->account_id,
                    'transaction_type' => 'income_from_sale',
                    'amount' => $invoiceDetail['returned_quantity_amount'],
                    'invoice_details' => $invoiceDetail,
                    'timestamp' => now()->toISOString()
                ]);

                $this->doAccountTransaction(
                    $incomeFromSaleAccount->account_id,
                    $incomeFromSaleAccount->decrease,
                    'Sales income debited via credit note',
                    $invoiceDetail['returned_quantity_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $this->doAccountTransaction(
                    $vatOutputAccount->account_id,
                    $vatOutputAccount->decrease,
                    'VAT output debited via credit note',
                    $invoiceDetail['tax_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $this->doAccountTransaction(
                    $accountReceivable->account_id,
                    $accountReceivable->decrease,
                    'Accounts receivable credited via credit note',
                    $invoiceDetail['returned_quantity_amount'] + $invoiceDetail['tax_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $creditNote->creditNoteSaleInvoices()->create($data);

                // Check if the total returned quantity equals the original invoice quantity
                $totalReturnedQuantity = $creditNote->creditNoteItems()
                    ->where('sale_invoice_id', $invoiceDetail['sale_invoice_id'])
                    ->sum('returned_quantity');
                    
                $totalOriginalQuantity = $saleInvoice->saleInvoiceItems->sum('delivered_quantity');
                
                // Get all credit notes for this invoice to calculate total returned
                $allReturnedQuantity = $saleInvoice->creditNoteSaleInvoice()
                    ->with('creditNote.creditNoteItems')
                    ->get()
                    ->flatMap(function($link) {
                        return $link->creditNote->creditNoteItems;
                    })
                    ->where('sale_invoice_id', $invoiceDetail['sale_invoice_id'])
                    ->sum('returned_quantity');
                
                if ($allReturnedQuantity >= $totalOriginalQuantity) {
                    $saleInvoice->update([
                        'status' => StatusEnum::Completed->value,
                    ]);
                } else {
                    $saleInvoice->update([
                        'status' => StatusEnum::Partial->value,
                    ]);
                }
            }

            // Load the credit note with relationships for response
            $creditNote = $creditNote->load(['customer', 'returnedBy', 'creditNoteItems', 'creditNoteSaleInvoices']);
            
            // Add remaining quantity information to response
            $creditNote->remaining_quantities = $remainingQuantities;
            
            // Log successful credit note creation
            Log::info('Credit Note Created Successfully', [
                'credit_note_id' => $creditNote->id,
                'credit_note_code' => $creditNote->credit_note_code,
                'total_items' => $creditNote->creditNoteItems->count(),
                'total_amount' => $creditNote->creditNoteItems->sum('total_cost'),
                'customer_id' => $creditNote->customer_id,
                'return_by_id' => $creditNote->returned_by,
                'timestamp' => now()->toISOString()
            ]);
            
            return $creditNote;
        }, 'Credit note created successfully.', 'Credit note creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(CreditNote $creditNote)
    {
        return $this->doDBTransaction(function () use ($creditNote) {
            return CreditNote::query()
                ->with(['customer', 'returnedBy', 'creditNoteItems', 'creditNoteSaleInvoices'])
                ->find($creditNote->id);
        }, 'Credit note retrieved successfully.', 'Credit note retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CreditNote $creditNote)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CreditNote $creditNote)
    {
        // Preprocessing: handle both singular and plural sale_invoice_id formats
        if ($request->has('sale_invoice_id') && !$request->has('sale_invoice_ids')) {
            $request->merge(['sale_invoice_ids' => $request->sale_invoice_id]);
        }
        
        // Validate the request based on the type of items being returned
        $validator = Validator::make($request->all(), [
            'credit_note_code' => 'required|string',
            'customer_type' => 'required|in:existing,walk-in',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'return_by_id' => 'required|exists:users,id',
            'return_type' => 'required',
            'sale_invoice_ids' => 'required',
            'credit_note_for' => 'required|in:1,2,3', // 1=Finished Goods, 2=Raw Materials, 3=Miscellaneous
            'description' => 'nullable',
            'terms_and_conditions' => 'nullable',
            'credit_note_date' => 'required|date',
            'credit_note_items' => 'required|array|min:1',
            'credit_note_items.*.id' => 'nullable|exists:credit_note_items,id',
            'credit_note_items.*.sale_invoice_id' => 'required|exists:sale_invoices,id',
            'credit_note_items.*.description' => 'nullable|string',
            'credit_note_items.*.raw_product_id' => [
                Rule::requiredIf(function () use ($request) {
                    return in_array($request->credit_note_for, [1, 2]);
                }),
                'nullable',
                'exists:raw_products,id,deleted_at,NULL'
            ],
            'credit_note_items.*.product_assembly_id' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'exists:product_assemblies,id,deleted_at,NULL'
            ],
            'credit_note_items.*.batch_number' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'string'
            ],
            'credit_note_items.*.capacity' => [
                Rule::requiredIf(function () use ($request) {
                    return $request->credit_note_for == 1;
                }),
                'nullable',
                'numeric'
            ],
            'credit_note_items.*.quantity' => 'required|numeric|min:0',
            'credit_note_items.*.returned_quantity' => 'required|numeric|min:1',
            'credit_note_items.*.retail_price' => 'required|numeric|min:0',
            'credit_note_items.*.tax_rate' => 'required|numeric|min:0',
            'credit_note_items.*.tax_amount' => 'required|numeric|min:0',
            'credit_note_items.*.tax_category_id' => 'nullable|exists:tax_categories,id',
            'credit_note_items.*.discount_type' => 'nullable|in:fixed,percentage',
            'credit_note_items.*.discount_amount_rate' => 'nullable|numeric|min:0',
            'credit_note_items.*.total_cost' => 'nullable|numeric|min:0',
        ]);
        
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }
        
        // Validate tax amounts and total costs
        foreach ($request->credit_note_items as $index => $item) {
            // Calculate expected tax amount based on tax rate
            $expectedTaxAmount = ($item['returned_quantity'] * $item['retail_price'] * $item['tax_rate']) / 100;
            
            // Allow a small difference for floating point precision
            if (abs($expectedTaxAmount - $item['tax_amount']) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => "Tax amount for item at index $index is incorrect. Expected: $expectedTaxAmount, Got: {$item['tax_amount']}"
                ], 422);
            }
            
            // Calculate expected total cost
            $expectedTotalCost = ($item['returned_quantity'] * $item['retail_price']) + $item['tax_amount'];
            
            // Apply discount if provided
            if (isset($item['discount_type']) && isset($item['discount_amount_rate']) && $item['discount_amount_rate'] > 0) {
                if ($item['discount_type'] === 'fixed') {
                    $expectedTotalCost -= $item['discount_amount_rate'];
                } else if ($item['discount_type'] === 'percentage') {
                    $expectedTotalCost -= ($item['returned_quantity'] * $item['retail_price'] * $item['discount_amount_rate'] / 100);
                }
            }
            
            // Apply original invoice discount if provided
            if (isset($item['original_invoice_discount_amount']) && $item['original_invoice_discount_amount'] > 0) {
                // Simply subtract the discount amount as calculated by the frontend
                // The frontend should already handle the proportional calculation for overall discounts
                $expectedTotalCost -= $item['original_invoice_discount_amount'];
            }
            
            // Ensure total cost matches calculation
            if (isset($item['total_cost']) && abs($expectedTotalCost - $item['total_cost']) > 0.01) {
                return response()->json([
                    'success' => false,
                    'message' => "Total cost for item at index $index is incorrect. Expected: $expectedTotalCost, Got: {$item['total_cost']}"
                ], 422);
            }
        }
        
        return $this->doDBTransaction(function () use ($request, $creditNote) {
            $fillingAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'manufacturing')
                ->where('name', 'finish_goods_account_id')
                ->first();
            if (!$fillingAccount) {
                throw new \Exception('Please select an account for finished goods.');
            }

            $rawMaterialAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'inventory')
                ->where('name', 'raw_material_stock_accounting_id')
                ->first();
            if (!$rawMaterialAccount) {
                throw new \Exception('Please select an account for raw material stock.');
            }

            $accountPayable = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'payable_account_id')
                ->first();
            if (!$accountPayable) {
                throw new \Exception('Please select an account for account payable.');
            }

            $accountReceivable = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->first();
            if (!$accountReceivable) {
                throw new \Exception('Please select an account for account receivable.');
            }

            $vatOutputAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'vat_output_account_id')
                ->first();
            if (!$vatOutputAccount) {
                throw new \Exception('Please select an account for vat output.');
            }

            $costOfGoodSoldAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_raw_material_account_id')
                ->first();
            if (!$costOfGoodSoldAccount) {
                throw new \Exception('Please select an account for cost of goods sold (Raw Material).');
            }

            $incomeFromSaleAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'sale_income_account_id')
                ->first();
            if (!$incomeFromSaleAccount) {
                throw new \Exception('Please select an account for income from sale.');
            }

            // Delete old accounting transactions
            \App\Models\Finance\AccountTransaction::where('source_type', CreditNote::class)
                ->where('source_id', $creditNote->id)
                ->delete();
                
            // Delete old credit note sale invoice links
            $creditNote->creditNoteSaleInvoices()->delete();
            
            // Get existing credit note items
            $existingItems = $creditNote->creditNoteItems()->get()->keyBy('id');
            
            // Update credit note
            $creditNote->credit_note_code = $request->credit_note_code;
            $creditNote->customer_type = $request->customer_type;
            
            if ($request->customer_type === 'existing') {
                $creditNote->customer_id = $request->customer_id;
                $creditNote->customer_name = null;
                $creditNote->customer_email = null;
                $creditNote->customer_phone = null;
                $creditNote->customer_trn = null;
                $creditNote->customer_address = null;
            } else {
                // For walk-in customers
                // Find the customer type ID for walk-in customers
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
                    $creditNote->customer_id = $existingCustomer->id;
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
                    
                    // Create a contact person for the walk-in customer
                    $contactPerson = new ContactPerson([
                        'relation_id' => $customer->id,
                        'relation_type' => 2, // 2 = customer
                        'is_active' => 1,
                        'name' => $request->customer_name,
                        'phone' => $request->customer_phone,
                        'email' => $request->customer_email ?? '',
                    ]);
                    $contactPerson->save();
                    
                    $creditNote->customer_id = $customer->id;
                }
                
                // For walk-in customers
                $creditNote->customer_name = $request->customer_name;
                $creditNote->customer_email = $request->customer_email;
                $creditNote->customer_phone = $request->customer_phone;
                $creditNote->customer_trn = $request->customer_trn;
                $creditNote->customer_address = $request->customer_address;
            }
            
            $creditNote->returned_by = $request->return_by_id;
            $creditNote->return_type = $request->return_type;
            $creditNote->sale_invoice_ids = json_encode($request->sale_invoice_ids);
            $creditNote->credit_note_for = $request->credit_note_for;
            $creditNote->description = $request->description;
            $creditNote->terms_and_conditions = $request->terms_and_conditions;
            $creditNote->credit_note_date = $request->credit_note_date ? date('Y-m-d', strtotime($request->credit_note_date)) : now();
            $creditNote->save();

            $invoiceDetails = [];
            $costOfGoodSold = 0;
            $returnedCost = 0;
            $remainingQuantities = [];
            
            // Process each item in the request
            foreach ($request->credit_note_items as $itemData) {
                $item = (array)$itemData;
                
                // Get the values for calculations
                $tax_rate = $item['tax_rate'] ?? 0;
                $returned_quantity = $item['returned_quantity'];
                $retail_price = $item['retail_price'];
                $tax_amount = $item['tax_amount'] ?? (($returned_quantity * $retail_price * $tax_rate) / 100);
                
                // Calculate total cost
                $total_cost = ($returned_quantity * $retail_price) + $tax_amount;
                
                // Apply discount if provided
                if (isset($item['discount_type']) && isset($item['discount_amount_rate']) && $item['discount_amount_rate'] > 0) {
                    if ($item['discount_type'] === 'fixed') {
                        $total_cost -= $item['discount_amount_rate'];
                    } else if ($item['discount_type'] === 'percentage') {
                        $total_cost -= ($returned_quantity * $retail_price * $item['discount_amount_rate'] / 100);
                    }
                }
                
                // Prepare credit note item data
                $creditNoteItemData = [
                    'sale_invoice_id' => $item['sale_invoice_id'],
                    'description' => $item['description'] ?? null,
                    'quantity' => $item['quantity'],
                    'returned_quantity' => $returned_quantity,
                    'retail_price' => $retail_price,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                    'tax_rate' => $tax_rate,
                    'tax_amount' => $tax_amount,
                    'discount_type' => $item['discount_type'] ?? 'fixed',
                    'discount_amount_rate' => $item['discount_amount_rate'] ?? 0,
                    'total_cost' => $item['total_cost'] ?? $total_cost,
                ];
                
                // Add product-specific fields based on credit_note_for type
                if ($request->credit_note_for != 3) { // Not miscellaneous
                    $creditNoteItemData['raw_product_id'] = $item['raw_product_id'];
                    
                    if ($request->credit_note_for == 1) { // Finished goods
                        $creditNoteItemData['product_assembly_id'] = $item['product_assembly_id'];
                        $creditNoteItemData['batch_number'] = $item['batch_number'];
                        $creditNoteItemData['capacity'] = $item['capacity'];
                    }
                }
                
                // Create or update the credit note item
                if (isset($item['id']) && !empty($item['id'])) {
                    // Update existing item
                    if (isset($existingItems[$item['id']])) {
                        $existingItem = $existingItems[$item['id']];
                        
                        // Handle stock adjustments for quantity changes
                        $quantityDiff = $returned_quantity - $existingItem->returned_quantity;
                        
                        if ($quantityDiff != 0) {
                            // Adjust stock based on the difference in quantities
                            if ($request->credit_note_for == 1) { // Finished goods
                                $this->adjustFinishedGoodsStock($item, $quantityDiff);
                            } 
                            else if ($request->credit_note_for == 2) { // Raw materials
                                $this->adjustRawMaterialStock($item, $quantityDiff);
                            }
                            // Miscellaneous items (type 3) don't need stock adjustments
                        }
                        
                        $existingItem->update($creditNoteItemData);
                        $creditNoteItem = $existingItem;
                        
                        // Remove from existing items array to track what needs to be deleted
                        unset($existingItems[$item['id']]);
                    } else {
                        // Create new item if ID doesn't match any existing items
                        $creditNoteItem = $creditNote->creditNoteItems()->create($creditNoteItemData);
                        
                        // Adjust stock for new items
                        if ($request->credit_note_for == 1) { // Finished goods
                            $this->adjustFinishedGoodsStock($item, $returned_quantity);
                        } 
                        else if ($request->credit_note_for == 2) { // Raw materials
                            $this->adjustRawMaterialStock($item, $returned_quantity);
                        }
                    }
                } else {
                    // Create new item
                    $creditNoteItem = $creditNote->creditNoteItems()->create($creditNoteItemData);
                    
                    // Adjust stock for new items
                    if ($request->credit_note_for == 1) { // Finished goods
                        $this->adjustFinishedGoodsStock($item, $returned_quantity);
                    } 
                    else if ($request->credit_note_for == 2) { // Raw materials
                        $this->adjustRawMaterialStock($item, $returned_quantity);
                    }
                    // Miscellaneous items (type 3) don't need stock adjustments
                }
                
                $saleInvoice = SaleInvoice::query()->find($item['sale_invoice_id']);
                $invoiceReceivedPayment = $saleInvoice->customerPayments ? 
                    $saleInvoice->customerPayments->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])->sum('received_amount') : 0;
                
                // Store remaining quantity information for response
                $remainingQuantities[] = [
                    'credit_note_item_id' => $creditNoteItem->id,
                    'available_quantity' => $item['available_quantity'] ?? 0,
                    'already_returned_quantity' => $item['already_returned_quantity'] ?? 0,
                    'returned_quantity' => $returned_quantity,
                    'remaining_quantity' => $item['remaining_quantity'] ?? 0
                ];
                
                // Track invoice details for accounting
                if (isset($invoiceDetails[$saleInvoice->id])) {
                    $invoiceDetails[$saleInvoice->id]['quantity'] += $item['quantity'];
                    $invoiceDetails[$saleInvoice->id]['returned_quantity_amount'] += ($returned_quantity * $retail_price);
                    $invoiceDetails[$saleInvoice->id]['returned_quantity'] += $returned_quantity;
                    $invoiceDetails[$saleInvoice->id]['tax_amount'] += $tax_amount;
                } else {
                    $invoiceDetails[$saleInvoice->id] = [
                        'sale_invoice_id' => $saleInvoice->id,
                        'quantity' => $item['quantity'],
                        'sale_invoice_amount' => $saleInvoice->total_amount,
                        'returned_quantity_amount' => $returned_quantity * $retail_price,
                        'received_amount' => $invoiceReceivedPayment,
                        'remaining_amount' => $saleInvoice->total_amount - $invoiceReceivedPayment,
                        'returned_quantity' => $returned_quantity,
                        'tax_amount' => $tax_amount,
                        'status' => $saleInvoice->status,
                    ];
                }

                // Calculate costs for accounting
                if ($request->credit_note_for == 1) { // Finished goods
                    if (isset($item['raw_product_id']) && isset($item['batch_number'])) {
                        $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
                        $production = Production::query()->where('batch_number', $item['batch_number'])->first();
                        
                        if ($production) {
                            $productAssemblyItems = $production->productAssembly->productAssemblyItems()
                                ->where('lab_reference', $production->lab_reference)
                                ->get();
                            
                            $formulaCost = $productAssemblyItems->sum('total');
                            $valuationPrice = getValuatedUnitPrice($rawProductDetail->id, 'opening_price');
                            $totalCost = ($formulaCost * ($item['capacity'] ?? 0)) + ($valuationPrice * $returned_quantity);
                            $costOfGoodSold += $totalCost;
                        }
                    }
                } 
                else if ($request->credit_note_for == 2) { // Raw materials
                    if (isset($item['raw_product_id'])) {
                        $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
                        if ($rawProductDetail) {
                            $valuationPrice = getValuatedUnitPrice($rawProductDetail->id, 'opening_price');
                            $totalCost = $valuationPrice * $returned_quantity;
                            $costOfGoodSold += $totalCost;
                        }
                    }
                }
                else if ($request->credit_note_for == 3) { // Miscellaneous
                    // For miscellaneous items, use the retail price as the cost
                    $totalCost = $retail_price * $returned_quantity;
                    $costOfGoodSold += $totalCost;
                }

                    // Determine which inventory account to use based on credit_note_for
                $inventoryAccount = null;
                $accountName = '';
                
                if ($request->credit_note_for == 1) { // Finished goods
                    $inventoryAccount = $fillingAccount;
                    $accountName = 'Finished goods';
                } else if ($request->credit_note_for == 2) { // Raw materials
                    $inventoryAccount = $rawMaterialAccount;
                    $accountName = 'Raw material';
                } else { // Miscellaneous - use finished goods as fallback
                    $inventoryAccount = $fillingAccount;
                    $accountName = 'Finished goods';
                }

                // Create accounting transaction for this item
                $this->doAccountTransaction(
                    $inventoryAccount->account_id,
                    $inventoryAccount->increase,
                    $accountName . ' inventory debited via credit note (updated)',
                    $totalCost ?? 0,
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );
            }
            
            // Delete remaining old items that aren't in the update
            foreach ($existingItems as $existingItem) {
                // Reverse stock adjustments for deleted items
                if ($request->credit_note_for == 1) { // Finished goods
                    $this->adjustFinishedGoodsStock([
                        'raw_product_id' => $existingItem->raw_product_id,
                        'product_assembly_id' => $existingItem->product_assembly_id,
                        'batch_number' => $existingItem->batch_number,
                        'capacity' => $existingItem->capacity
                    ], -$existingItem->returned_quantity); // Negative value to decrease stock
                } 
                else if ($request->credit_note_for == 2) { // Raw materials
                    $this->adjustRawMaterialStock([
                        'raw_product_id' => $existingItem->raw_product_id
                    ], -$existingItem->returned_quantity); // Negative value to decrease stock
                }
                
                $existingItem->delete();
            }

            // Create accounting transactions
            $this->doAccountTransaction(
                $costOfGoodSoldAccount->account_id,
                $costOfGoodSoldAccount->decrease,
                'Cost of goods sold credited via credit note (updated)',
                $costOfGoodSold,
                'credit_note',
                CreditNote::class,
                $creditNote->id,
            );

            foreach ($invoiceDetails as $invoiceDetail) {
                $saleInvoice = SaleInvoice::query()->find($invoiceDetail['sale_invoice_id']);
                $data = [
                    'sale_invoice_id' => $invoiceDetail['sale_invoice_id'],
                    'invoice_amount' => $invoiceDetail['sale_invoice_amount'],
                    'returning_amount' => $invoiceDetail['returned_quantity_amount'],
                    'tax_amount' => $invoiceDetail['tax_amount'],
                ];

                $this->doAccountTransaction(
                    $incomeFromSaleAccount->account_id,
                    $incomeFromSaleAccount->decrease,
                    'Sales income debited via credit note (updated)',
                    $invoiceDetail['returned_quantity_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $this->doAccountTransaction(
                    $vatOutputAccount->account_id,
                    $vatOutputAccount->decrease,
                    'VAT output debited via credit note (updated)',
                    $invoiceDetail['tax_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $this->doAccountTransaction(
                    $accountReceivable->account_id,
                    $accountReceivable->decrease,
                    'Accounts receivable credited via credit note (updated)',
                    $invoiceDetail['returned_quantity_amount'] + $invoiceDetail['tax_amount'],
                    'credit_note',
                    CreditNote::class,
                    $creditNote->id,
                );

                $creditNote->creditNoteSaleInvoices()->create($data);

                // Check if the total returned quantity equals the original invoice quantity
                $totalReturnedQuantity = $creditNote->creditNoteItems()
                    ->where('sale_invoice_id', $invoiceDetail['sale_invoice_id'])
                    ->sum('returned_quantity');
                    
                $totalOriginalQuantity = $saleInvoice->saleInvoiceItems->sum('delivered_quantity');
                
                // Get all credit notes for this invoice to calculate total returned
                $allReturnedQuantity = $saleInvoice->creditNoteSaleInvoice()
                    ->with('creditNote.creditNoteItems')
                    ->get()
                    ->flatMap(function($link) {
                        return $link->creditNote->creditNoteItems;
                    })
                    ->where('sale_invoice_id', $invoiceDetail['sale_invoice_id'])
                    ->sum('returned_quantity');
                
                if ($allReturnedQuantity >= $totalOriginalQuantity) {
                    $saleInvoice->update([
                        'status' => StatusEnum::Completed->value,
                    ]);
                } else {
                    $saleInvoice->update([
                        'status' => StatusEnum::Partial->value,
                    ]);
                }
            }

            // Load the credit note with relationships for response
            $creditNote = $creditNote->load(['customer', 'returnedBy', 'creditNoteItems', 'creditNoteSaleInvoices']);
            
            // Add remaining quantity information to response
            $creditNote->remaining_quantities = $remainingQuantities;
            
            return $creditNote;
        }, 'Credit note updated successfully.', 'Credit note update failed.');
    }
    
    /**
     * Restore stock for credit note items
     */
    private function restoreStockForCreditNote($item, $returnedQuantity, $creditNoteFor)
    {
        // Log stock restoration attempt
        Log::info('Credit Note Stock Restoration Attempt', [
            'returned_quantity' => $returnedQuantity,
            'credit_note_for' => $creditNoteFor,
            'item_details' => $item,
            'has_product_assembly_id' => isset($item['product_assembly_id']),
            'has_raw_product_id' => isset($item['raw_product_id']),
            'timestamp' => now()->toISOString()
        ]);

        if ($returnedQuantity <= 0) {
            Log::info('Credit Note Stock Restoration Skipped - Zero Quantity', [
                'returned_quantity' => $returnedQuantity,
                'timestamp' => now()->toISOString()
            ]);
            return;
        }

        if ($creditNoteFor == 1 && isset($item['product_assembly_id']) && isset($item['raw_product_id'])) {
            // Finished goods
            Log::info('Credit Note Stock Restoration - Finished Goods', [
                'product_assembly_id' => $item['product_assembly_id'],
                'raw_product_id' => $item['raw_product_id'],
                'batch_number' => $item['batch_number'] ?? null,
                'returned_quantity' => $returnedQuantity,
                'timestamp' => now()->toISOString()
            ]);
            $this->adjustFinishedGoodsStock($item, $returnedQuantity);
        } elseif ($creditNoteFor == 2 && isset($item['raw_product_id'])) {
            // Raw materials
            Log::info('Credit Note Stock Restoration - Raw Materials', [
                'raw_product_id' => $item['raw_product_id'],
                'returned_quantity' => $returnedQuantity,
                'timestamp' => now()->toISOString()
            ]);
            $this->adjustRawMaterialStock($item, $returnedQuantity);
        } else {
            Log::info('Credit Note Stock Restoration - No Stock Adjustment Required', [
                'credit_note_for' => $creditNoteFor,
                'has_product_assembly_id' => isset($item['product_assembly_id']),
                'has_raw_product_id' => isset($item['raw_product_id']),
                'timestamp' => now()->toISOString()
            ]);
        }
        // Note: Miscellaneous items (credit_note_for == 3) don't require stock adjustment
    }
    
    /**
     * Helper method to adjust stock for finished goods
     */
    private function adjustFinishedGoodsStock($item, $quantityChange)
    {
        // Log finished goods stock adjustment attempt
        Log::info('Credit Note Finished Goods Stock Adjustment Attempt', [
            'raw_product_id' => $item['raw_product_id'] ?? null,
            'product_assembly_id' => $item['product_assembly_id'] ?? null,
            'batch_number' => $item['batch_number'] ?? null,
            'quantity_change' => $quantityChange,
            'has_required_fields' => isset($item['raw_product_id']) && isset($item['product_assembly_id']) && isset($item['batch_number']),
            'timestamp' => now()->toISOString()
        ]);

        if (!isset($item['raw_product_id']) || !isset($item['product_assembly_id']) || !isset($item['batch_number'])) {
            Log::info('Credit Note Finished Goods Stock Adjustment Skipped - Missing Required Fields', [
                'has_raw_product_id' => isset($item['raw_product_id']),
                'has_product_assembly_id' => isset($item['product_assembly_id']),
                'has_batch_number' => isset($item['batch_number']),
                'timestamp' => now()->toISOString()
            ]);
            return;
        }
        
        $productStock = ProductStock::query()
            ->where([
                'stock_type' => 'finish_goods',
                'product_assembly_id' => $item['product_assembly_id'],
                'batch_number' => $item['batch_number'],
                'raw_product_id' => $item['raw_product_id']
            ])
            ->first();

        // Log stock search result
        Log::info('Credit Note Finished Goods Stock Search Result', [
            'stock_found' => $productStock ? true : false,
            'stock_id' => $productStock ? $productStock->id : null,
            'current_quantity' => $productStock ? $productStock->quantity : null,
            'quantity_change' => $quantityChange,
            'search_criteria' => [
                'stock_type' => 'finish_goods',
                'product_assembly_id' => $item['product_assembly_id'],
                'batch_number' => $item['batch_number'],
                'raw_product_id' => $item['raw_product_id']
            ],
            'timestamp' => now()->toISOString()
        ]);

        if ($productStock) {
            $newQuantity = $productStock->quantity + $quantityChange;
            Log::info('Credit Note Finished Goods Stock Updated', [
                'stock_id' => $productStock->id,
                'old_quantity' => $productStock->quantity,
                'new_quantity' => $newQuantity,
                'quantity_change' => $quantityChange,
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                'timestamp' => now()->toISOString()
            ]);
            
            $productStock->update([
                'quantity' => $newQuantity,
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                'no_of_revision' => $productStock->no_of_revision + 1,
                'is_revised' => true
            ]);
        } else if ($quantityChange > 0) {
            // Only create new stock if we're adding stock (not for negative adjustments)
            $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
            if ($rawProductDetail) {
                ProductStock::query()->create([
                    'stock_type' => 'finish_goods',
                    'product_assembly_id' => $item['product_assembly_id'],
                    'batch_number' => $item['batch_number'],
                    'raw_product_id' => $item['raw_product_id'],
                    'unit_id' => $rawProductDetail->unit_id,
                    'sub_unit_id' => $rawProductDetail->sub_unit_id,
                    'capacity' => $item['capacity'] ?? 0,
                    'quantity' => $quantityChange,
                    'stock_status' => 'in_stock',
                    'no_of_revision' => 0,
                    'is_revised' => false
                ]);
            }
        }
    }
    
    /**
     * Helper method to adjust stock for raw materials
     */
    private function adjustRawMaterialStock($item, $quantityChange)
    {
        // Log raw material stock adjustment attempt
        Log::info('Credit Note Raw Material Stock Adjustment Attempt', [
            'raw_product_id' => $item['raw_product_id'] ?? null,
            'quantity_change' => $quantityChange,
            'has_raw_product_id' => isset($item['raw_product_id']),
            'timestamp' => now()->toISOString()
        ]);

        if (!isset($item['raw_product_id'])) {
            Log::info('Credit Note Raw Material Stock Adjustment Skipped - Missing Raw Product ID', [
                'timestamp' => now()->toISOString()
            ]);
            return;
        }
        
        $productStock = ProductStock::query()
            ->where([
                'stock_type' => 'raw_product',
                'raw_product_id' => $item['raw_product_id']
            ])
            ->first();

        // Log stock search result
        Log::info('Credit Note Raw Material Stock Search Result', [
            'stock_found' => $productStock ? true : false,
            'stock_id' => $productStock ? $productStock->id : null,
            'current_quantity' => $productStock ? $productStock->quantity : null,
            'quantity_change' => $quantityChange,
            'search_criteria' => [
                'stock_type' => 'raw_product',
                'raw_product_id' => $item['raw_product_id']
            ],
            'timestamp' => now()->toISOString()
        ]);
            
        if ($productStock) {
            $newQuantity = $productStock->quantity + $quantityChange;
            Log::info('Credit Note Raw Material Stock Updated', [
                'stock_id' => $productStock->id,
                'old_quantity' => $productStock->quantity,
                'new_quantity' => $newQuantity,
                'quantity_change' => $quantityChange,
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                'timestamp' => now()->toISOString()
            ]);
            
            $productStock->update([
                'quantity' => $newQuantity,
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                'no_of_revision' => $productStock->no_of_revision + 1,
                'is_revised' => true
            ]);
        } else if ($quantityChange > 0) {
            // Only create new stock if we're adding stock (not for negative adjustments)
            $rawProductDetail = RawProduct::query()->find($item['raw_product_id']);
            if ($rawProductDetail) {
                ProductStock::query()->create([
                    'stock_type' => 'raw_product',
                    'raw_product_id' => $item['raw_product_id'],
                    'unit_id' => $rawProductDetail->unit_id,
                    'sub_unit_id' => $rawProductDetail->sub_unit_id,
                    'quantity' => $quantityChange,
                    'stock_status' => 'in_stock',
                    'no_of_revision' => 0,
                    'is_revised' => false
                ]);
            }
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CreditNote $creditNote)
    {
        //
    }

    /**
     * Get all credit notes for a specific sale invoice
     */
    public function getByCreditNoteBySaleInvoice($saleInvoiceId)
    {
        return $this->doDBTransaction(function () use ($saleInvoiceId) {
            $saleInvoice = SaleInvoice::with([
                'saleInvoiceItems',
                'creditNoteSaleInvoice.creditNote.creditNoteItems'
            ])->findOrFail($saleInvoiceId);
            
            // Calculate remaining quantities for each invoice item
            $saleInvoiceItems = $saleInvoice->saleInvoiceItems->map(function($item) use ($saleInvoice) {
                $originalQuantity = $item->delivered_quantity;
                $returnedQuantity = 0;
                
                // Calculate total returned quantity for this item
                if ($saleInvoice->creditNoteSaleInvoice) {
                    foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                        if ($creditNoteLink->creditNote) {
                            foreach ($creditNoteLink->creditNote->creditNoteItems as $returnedItem) {
                                $matches = false;
                                
                                // Match by product id or description
                                if (
                                    ($item->product_assembly_id && $returnedItem->product_assembly_id == $item->product_assembly_id) ||
                                    ($item->raw_product_id && $returnedItem->raw_product_id == $item->raw_product_id) ||
                                    ($item->description && $returnedItem->description == $item->description)
                                ) {
                                    $returnedQuantity += $returnedItem->returned_quantity;
                                }
                            }
                        }
                    }
                }
                
                $item->original_quantity = $originalQuantity;
                $item->returned_quantity = $returnedQuantity;
                $item->remaining_quantity = max(0, $originalQuantity - $returnedQuantity);
                
                return $item;
            });
            
            $creditNotes = CreditNote::whereHas('creditNoteSaleInvoices', function($query) use ($saleInvoiceId) {
                $query->where('sale_invoice_id', $saleInvoiceId);
            })
            ->with([
                'customer', 
                'returnedBy', 
                'creditNoteItems' => function($query) use ($saleInvoiceId) {
                    $query->where('sale_invoice_id', $saleInvoiceId);
                }, 
                'creditNoteSaleInvoices' => function($query) use ($saleInvoiceId) {
                    $query->where('sale_invoice_id', $saleInvoiceId);
                }
            ])
            ->get();
            
            return [
                'sale_invoice' => $saleInvoice,
                'sale_invoice_items' => $saleInvoiceItems,
                'credit_notes' => $creditNotes,
                'total_original_quantity' => $saleInvoiceItems->sum('original_quantity'),
                'total_returned_quantity' => $saleInvoiceItems->sum('returned_quantity'),
                'total_remaining_quantity' => $saleInvoiceItems->sum('remaining_quantity')
            ];
        }, 'Credit notes retrieved successfully.', 'Credit notes retrieval failed.');
    }

    public function printCreditNotes(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $creditNotes = CreditNote::query()->with(['customer', 'returnedBy', 'creditNoteItems', 'creditNoteSaleInvoices'])->whereIn('id', $request->ids)->get();

            foreach ($creditNotes as $creditNote) {
                $this->recordActivity($creditNote, 'Credit note retrieved', EventTypeEnum::RETRIEVED->value);
            }
            return $creditNotes;
        }, 'Credit notes retrieved successfully.', 'Credit notes retrieval failed.');
    }
}
