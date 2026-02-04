<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\EmployeeCommission;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerType;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteItem;
use App\Models\Sale\Quotation;
use App\Models\Sale\SaleInvoice;
use App\Models\Sale\SaleOrder;
use App\Models\Sale\CreditNoteSaleInvoice;
use App\Models\Warehouse\ProductStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\General\ContactPerson;
use App\Enums\PaymentStatusEnum;
use App\Traits\AccountTransactionTrait;
use Illuminate\Support\Facades\Log;

class SaleInvoiceController extends BaseAPIController
{
    use AccountTransactionTrait;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return SaleInvoice::with([
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCity',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'customer', 
                'contactPerson', 
                'salesman',
                'saleOrder',
                'quotation',
                'saleInvoiceItems.productAssembly',
                'saleInvoiceItems.formulation',
                'saleInvoiceItems.rawProduct',
                'saleInvoiceItems.taxCategory'
            ])
                ->latest()
                ->get();
        }, 'Sale invoices retrieved successfully', 'Failed to retrieve sale invoices');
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
        Log::info('Sale Invoice Store Request', [
            'user_id' => auth()->id(),
            'request_payload' => $request->all(),
            'headers' => $request->headers->all(),
            'timestamp' => now()->toISOString()
        ]);

        // For miscellaneous items (invoice_for=3), use delivered_quantity as quantity if not provided
        if ($request->invoice_for == 3 && isset($request->items) && is_array($request->items)) {
            $items = $request->items;
            foreach ($items as $key => $item) {
                // Set quantity from delivered_quantity if missing
                if (!isset($item['quantity']) && isset($item['delivered_quantity'])) {
                    $items[$key]['quantity'] = $item['delivered_quantity'];
                }
                
                // Ensure all required fields have defaults for miscellaneous items
                if (!isset($item['product_assembly_id'])) {
                    $items[$key]['product_assembly_id'] = null;
                }
                if (!isset($item['raw_product_id'])) {
                    $items[$key]['raw_product_id'] = null;
                }
                if (!isset($item['capacity'])) {
                    $items[$key]['capacity'] = 0;
                }
            }
            $request->merge(['items' => $items]);
        }

        // Validate stock availability before proceeding
        $this->validateStockAvailability($request);

        // Enhanced validation for delivery note-based functionality
        $request->validate([
            'sale_invoice_code' => 'nullable|string|max:255',
            'invoice_for' => 'required|in:1,2,3',
            'quotation_id' => 'nullable|exists:quotations,id',
            'sale_order_id' => 'nullable|exists:sale_orders,id',
            'quotation_code' => 'nullable',
            'po_number' => 'nullable',
            'internal_document_no' => 'nullable',
            'is_overall_discount' => 'nullable|in:0,1',
            'overall_discount_amount' => 'nullable|numeric',
            'overall_discount_type' => 'nullable|string|in:fixed,percentage',
            'discount_amount' => 'nullable|numeric',
            'is_credit_invoice' => 'required|in:0,1',
            'is_proforma_invoice' => 'nullable|in:0,1',
            'terms_conditions' => 'nullable',
            'invoice_date' => 'required|date|date_format:Y-m-d',
            'salesman_id' => 'required|exists:users,id',
            'payment_terms' => 'nullable',
            'due_date' => 'nullable|date|date_format:Y-m-d',
            'customer_type' => 'required|in:walk-in,existing',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'contact_person_id' => 'required_if:customer_type,existing|exists:contact_persons,id',
            
            // Logistics and shipping fields
            'incoterm' => 'nullable|string|in:EXW,FOB,CIF,DAP,DDP',
            'logistics_items' => 'nullable|array',
            'logistics_items.*.description' => 'required_with:logistics_items|string|max:500',
            'logistics_items.*.quantity' => 'required_with:logistics_items|numeric|min:0.01',
            'logistics_items.*.unit_price' => 'required_with:logistics_items|numeric|min:0',
            'logistics_items.*.total_cost' => 'required_with:logistics_items|numeric|min:0',
            'logistics_total_cost' => 'nullable|numeric',
            
            // Delivery note-based fields
            'is_delivery_note_based' => 'nullable|boolean',
            'skip_stock_update' => 'nullable|boolean',
            'skip_accounting_transaction' => 'nullable|boolean',
            'selected_delivery_notes' => 'nullable|array',
            'selected_delivery_notes.*' => 'exists:delivery_notes,id',
            'delivery_note_ids' => 'nullable', // Support string or array format
            'delivery_note_id' => 'nullable|exists:delivery_notes,id', // Support single delivery note ID
            
            'items' => 'required|array|min:1',
            'items.*.description' => 'nullable|string',
            'items.*.product_assembly_id' => 'nullable', // Relaxed validation
            'items.*.raw_product_id' => 'nullable|required_if:invoice_for,2|exists:raw_products,id,deleted_at,NULL',
            'items.*.capacity' => 'required_if:invoice_for,1|numeric',
            'items.*.quantity' => 'required|numeric',
            'items.*.delivered_quantity' => 'required|numeric',
            'items.*.sale_price' => 'required|numeric',
            'items.*.discount_amount' => 'nullable|numeric',
            'items.*.discount_type' => 'nullable|string|in:fixed,percentage',
            'items.*.discount_value' => 'nullable|numeric',
            'items.*.sub_total' => 'required|numeric',
            'items.*.tax_category_id' => 'required|exists:tax_categories,id',
            'items.*.tax_rate' => 'required|numeric',
            'items.*.tax_amount' => 'required|numeric',
            'items.*.grand_total' => 'required|numeric',
            'items.*.delivery_note_id' => 'nullable|exists:delivery_notes,id',
            'items.*.from_delivery_note' => 'nullable|boolean',
            'items.*.sale_order_item_id' => 'nullable|exists:sale_order_items,id',
        ]);
        
        return $this->doDBTransaction(
            function () use ($request) {
                // Log the start of sale invoice creation transaction
                Log::info('Sale Invoice Creation Transaction Started', [
                    'user_id' => auth()->id(),
                    'invoice_for' => $request->invoice_for,
                    'customer_type' => $request->customer_type,
                    'is_credit_invoice' => $request->is_credit_invoice,
                    'is_delivery_note_based' => $request->is_delivery_note_based ?? false,
                    'timestamp' => now()->toISOString()
                ]);

                // Handle delivery note-based processing
                $isDeliveryNoteBased = $request->is_delivery_note_based ?? false;
                $skipStockUpdate = $request->skip_stock_update ?? false;
                $skipAccountingTransaction = $request->skip_accounting_transaction ?? false;
                
                // Handle delivery note IDs - support multiple formats
                $selectedDeliveryNotes = $request->selected_delivery_notes ?? [];
                
                // Handle single delivery_note_id (from payload)
                if ($request->has('delivery_note_id') && $request->delivery_note_id) {
                    $selectedDeliveryNotes = [(int) $request->delivery_note_id];
                }
                
                // Convert delivery_note_ids string to selected_delivery_notes array if provided
                if ($request->has('delivery_note_ids') && $request->delivery_note_ids) {
                    if (is_string($request->delivery_note_ids)) {
                        // Handle comma-separated string or single ID
                        $selectedDeliveryNotes = array_map('intval', explode(',', $request->delivery_note_ids));
                    } elseif (is_array($request->delivery_note_ids)) {
                        $selectedDeliveryNotes = array_map('intval', $request->delivery_note_ids);
                    } else {
                        $selectedDeliveryNotes = [(int) $request->delivery_note_ids];
                    }
                }

                // Also collect delivery note IDs from items if they have delivery_note_id
                $itemDeliveryNoteIds = [];
                if (isset($request->items) && is_array($request->items)) {
                    foreach ($request->items as $item) {
                        if (isset($item['delivery_note_id']) && $item['delivery_note_id']) {
                            $itemDeliveryNoteIds[] = (int) $item['delivery_note_id'];
                        }
                    }
                }
                
                // Merge all delivery note IDs and remove duplicates
                $selectedDeliveryNotes = array_unique(array_merge($selectedDeliveryNotes, $itemDeliveryNoteIds));

                // Convert boolean values to proper booleans
                if (is_numeric($isDeliveryNoteBased)) {
                    $isDeliveryNoteBased = (bool) $isDeliveryNoteBased;
                }
                if (is_string($isDeliveryNoteBased)) {
                    $isDeliveryNoteBased = in_array(strtolower($isDeliveryNoteBased), ['true', '1', 'yes']);
                }
                if (is_numeric($skipStockUpdate)) {
                    $skipStockUpdate = (bool) $skipStockUpdate;
                }
                if (is_string($skipStockUpdate)) {
                    $skipStockUpdate = in_array(strtolower($skipStockUpdate), ['true', '1', 'yes']);
                }
                if (is_numeric($skipAccountingTransaction)) {
                    $skipAccountingTransaction = (bool) $skipAccountingTransaction;
                }
                if (is_string($skipAccountingTransaction)) {
                    $skipAccountingTransaction = in_array(strtolower($skipAccountingTransaction), ['true', '1', 'yes']);
                }

                // Additional validation for delivery note-based invoices
                if ($isDeliveryNoteBased && !empty($selectedDeliveryNotes)) {
                    $this->validateDeliveryNoteBasedInvoice($request, $selectedDeliveryNotes);
                }

                // Get all required accounting configurations
                $unBilledReceivableAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'un_billed_receivable_account_id')
                    ->firstOrFail();
                    
                $unEarnedIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'un_earned_income_account_id')
                    ->firstOrFail();
                    
                $accountReceivable = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'receivable_account_id')
                    ->firstOrFail();
                    
                $vatOutputAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'vat_output_account_id')
                    ->firstOrFail();
                    
                $salesIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'sale_income_account_id')
                    ->firstOrFail();
                    
                $costOfGoodDeliveredAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'cost_of_good_sold_delivered_account_id')
                    ->firstOrFail();

                $costOfGoodSoldRawMaterialAccount = AccountingConfiguration::where('accounting_category', 'sales')
                    ->where('name', 'cost_of_good_sold_raw_material_account_id')
                    ->firstOrFail();

                // For Finished Goods COGS - use account 102 (Cost of Goods - Sold)
                $costOfGoodSoldFinishedAccount = (object)[
                    'account_id' => 102,
                    'increase' => 'debit',
                    'decrease' => 'credit'
                ];

                $finishGoodAccount = AccountingConfiguration::where('accounting_category', 'manufacturing')
                    ->where('name', 'finish_goods_account_id')
                    ->firstOrFail();
                    
                $rawMaterialAccount = AccountingConfiguration::where('accounting_category', 'inventory')
                    ->where('name', 'raw_material_stock_accounting_id')
                    ->firstOrFail();

                $quotationId = null;
                // First check if quotation_id is provided directly
                if ($request->has('quotation_id') && $request->quotation_id) {
                    $quotationId = $request->quotation_id;
                    
                    // Set sale_invoice_id in the quotation to link them
                    if ($quotationId) {
                        $quotation = Quotation::find($quotationId);
                        if ($quotation) {
                            // We'll update the quotation after the sale invoice is created
                        } else {
                            throw new \Exception('Quotation not found with ID: ' . $quotationId);
                        }
                    }
                } 
                // Fallback to quotation_code if provided (for backward compatibility)
                else if ($request->quotation_code) {
                    $quotation = Quotation::query()
                        ->where('quotation_code', $request->quotation_code)
                        ->first();
                    if (!$quotation) {
                        throw new \Exception('Quotation not found with code: ' . $request->quotation_code);
                    } else {
                        $quotationId = $quotation->id;
                        // We'll update the quotation after the sale invoice is created
                    }
                }

                $saleInvoice = new SaleInvoice();
                $saleInvoice->sale_invoice_code = $request->sale_invoice_code ?? generateCode('sale_invoice')['sale_invoice'];
                
                // Log sale invoice creation
                Log::info('Sale Invoice Created', [
                    'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                    'invoice_for' => $request->invoice_for,
                    'customer_type' => $request->customer_type,
                    'customer_id' => $request->customer_id ?? null,
                    'salesman_id' => $request->salesman_id,
                    'is_credit_invoice' => $request->is_credit_invoice,
                    'is_delivery_note_based' => $isDeliveryNoteBased,
                    'timestamp' => now()->toISOString()
                ]);
                $saleInvoice->invoice_date = $request->invoice_date ? Carbon::parse($request->invoice_date)->format('Y-m-d') : now();
                $saleInvoice->quotation_id = $quotationId;
                $saleInvoice->sale_order_id = $request->sale_order_id;
                $saleInvoice->invoice_for = $request->invoice_for;
                $saleInvoice->po_number = $request->po_number;
                $saleInvoice->is_credit_invoice = $request->is_credit_invoice;
                $saleInvoice->is_proforma_invoice = $request->is_proforma_invoice ?? 0;
                $saleInvoice->is_overall_discount = $request->is_overall_discount;
                $saleInvoice->overall_discount_amount = $request->overall_discount_amount ?? $request->discount_amount ?? 0;
                $saleInvoice->overall_discount_type = $request->overall_discount_type ?? 'fixed';
                $saleInvoice->discount_amount = $request->discount_amount ?? 0;
                $saleInvoice->payment_reference = $request->internal_document_no;
                $saleInvoice->due_date = $request->is_credit_invoice == 0 ? null : ($request->due_date ? Carbon::parse($request->due_date)->format('Y-m-d') : null);
                $saleInvoice->payment_terms = $request->is_credit_invoice == 0 ? null : $request->payment_terms;
                
                // Add delivery note-based fields
                $saleInvoice->is_delivery_note_based = $isDeliveryNoteBased;
                $saleInvoice->skip_stock_update = $skipStockUpdate;
                $saleInvoice->skip_accounting_transaction = $skipAccountingTransaction;
                $saleInvoice->delivery_note_ids = !empty($selectedDeliveryNotes) ? json_encode($selectedDeliveryNotes) : null;
                
                // Add logistics and shipping fields
                $saleInvoice->incoterm = $request->incoterm;
                
                // Handle customer_id for walk-in customers
                if ($request->customer_type === 'walk-in') {
                    // Find the customer type ID for walk-in customers
                    $walkInCustomerType = CustomerType::where('name', 'Walk-in')
                        ->orWhere('name', 'walk-in')
                        ->first();
                    
                    // Default to null if no walk-in type is found
                    $walkInTypeId = null;
                    if ($walkInCustomerType) {
                        $walkInTypeId = $walkInCustomerType->id;
                    }
                    
                    // First check if a customer with this phone already exists
                    $existingCustomerQuery = Customer::where('phone', $request->customer_phone);
                    
                    // If we found a walk-in customer type, filter by that type ID
                    if ($walkInTypeId) {
                        $existingCustomerQuery->where('customer_type_id', $walkInTypeId);
                    }
                    
                    $existingCustomer = $existingCustomerQuery->first();
                    
                    if ($existingCustomer) {
                        $saleInvoice->customer_id = $existingCustomer->id;
                        
                        // Find existing contact person or create one
                        $contactPerson = ContactPerson::where('relation_id', $existingCustomer->id)
                            ->where('relation_type', 2) // 2 = customer
                            ->first();
                            
                        if (!$contactPerson) {
                            $contactPerson = new ContactPerson([
                                'relation_id' => $existingCustomer->id,
                                'relation_type' => 2, // 2 = customer
                                'is_active' => 1,
                                'name' => $request->customer_name,
                                'phone' => $request->customer_phone,
                                'email' => $request->customer_email,
                            ]);
                            $contactPerson->save();
                        }
                        
                        $saleInvoice->contact_person_id = $contactPerson->id;
                    } else {
                        // Create a new walk-in customer
                        $customerType = CustomerType::where('name', 'Walk-in')
                            ->orWhere('name', 'walk-in')
                            ->first();
                            
                        // If we couldn't find a walk-in customer type, create one
                        if (!$customerType) {
                            $customerType = CustomerType::create([
                                'name' => 'Walk-in',
                                'description' => 'Walk-in customers',
                                'created_by' => auth()->id(),
                                'updated_by' => auth()->id()
                            ]);
                        }
                            
                        $customer = Customer::create([
                            'customer_code' => generateCode('customer')['customer'],
                            'customer_type_id' => $customerType->id,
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
                            'email' => $request->customer_email,
                        ]);
                        $contactPerson->save();
                        
                        $saleInvoice->customer_id = $customer->id;
                        $saleInvoice->contact_person_id = $contactPerson->id;
                    }
                } else {
                    $saleInvoice->customer_id = $request->customer_id;
                    $saleInvoice->contact_person_id = $request->contact_person_id;
                }
                
                $saleInvoice->salesman_id = $request->salesman_id;
                $saleInvoice->customer_type = $request->customer_type;
                $saleInvoice->customer_name = $request->customer_name;
                $saleInvoice->customer_email = $request->customer_email;
                $saleInvoice->customer_phone = $request->customer_phone;
                $saleInvoice->customer_trn = $request->customer_trn;
                $saleInvoice->customer_address = $request->customer_address;
                $saleInvoice->terms_conditions = $request->terms_conditions;
                $saleInvoice->save();

                // Handle delivery note creation/linking based on invoice type
                $deliveryNoteIdsArray = [];
                $deliveryNote = null; // Initialize variable to avoid undefined variable error
                
                if ($isDeliveryNoteBased && !empty($selectedDeliveryNotes)) {
                    // For delivery note-based invoices, link to existing delivery notes
                    $deliveryNoteIdsArray = $selectedDeliveryNotes;
                    $saleInvoice->deliveryNoteSaleInvoices()->createMany(array_map(function ($deliveryNoteId) {
                        return ['delivery_note_id' => $deliveryNoteId];
                    }, $deliveryNoteIdsArray));
                } elseif (!$isDeliveryNoteBased) {
                    // For regular invoices, create a new delivery note automatically
                    $deliveryNote = new DeliveryNote();
                    $deliveryNote->delivery_note_code = generateCode('delivery_note')['delivery_note'];
                    $deliveryNote->skip_quotation = 1;
                    $deliveryNote->generation_type = 'automatic';
                    $deliveryNote->delivery_note_for = $request->invoice_for;
                    
                    // If sale_order_id is provided, fetch delivery details from the sale order
                    if ($request->sale_order_id) {
                        $saleOrder = SaleOrder::find($request->sale_order_id);
                        if ($saleOrder) {
                            $deliveryNote->received_by = $saleOrder->received_by;
                            $deliveryNote->delivery_country_id = $saleOrder->delivery_country_id;
                            $deliveryNote->delivery_state_id = $saleOrder->delivery_state_id;
                            $deliveryNote->delivery_city_id = $saleOrder->delivery_city_id;
                            $deliveryNote->delivery_address = $saleOrder->delivery_address;
                            $deliveryNote->delivery_zip_code = $saleOrder->delivery_zip_code;
                            $deliveryNote->shipping_terms = $saleOrder->shipping_terms;
                            $deliveryNote->shipping_method = $saleOrder->shipping_method;
                            $deliveryNote->delivery_due_date = $saleOrder->delivery_date ? 
                                Carbon::parse($saleOrder->delivery_date)->format('Y-m-d') : 
                                Carbon::parse($request->is_credit_invoice == 0 ? $request->due_date : now())->format('Y-m-d');
                        }
                    } else {
                        $deliveryNote->receipt_delivery_due_days = $request->receipt_delivery_due_days ?? 1;
                        $deliveryNote->delivery_due_in_days = $request->delivery_due_in_days ?? 1;
                        $deliveryNote->delivery_due_date = Carbon::parse($request->is_credit_invoice == 0 ? $request->due_date : now())->format('Y-m-d');
                    }
                    
                    $deliveryNote->customer_type = $request->customer_type;
                    $deliveryNote->customer_name = $request->customer_name;
                    $deliveryNote->customer_email = $request->customer_email;
                    $deliveryNote->customer_phone = $request->customer_phone;
                    $deliveryNote->customer_trn = $request->customer_trn;
                    $deliveryNote->customer_address = $request->customer_address;
                    $deliveryNote->customer_id = $saleInvoice->customer_id;
                    $deliveryNote->contact_person_id = $saleInvoice->contact_person_id;
                    $deliveryNote->salesman_id = $request->salesman_id ?? null;
                    $deliveryNote->terms_conditions = $request->terms_conditions ?? null;
                    $deliveryNote->save();

                    $deliveryNoteIdsArray = [$deliveryNote->id];
                    $saleInvoice->deliveryNoteSaleInvoices()->createMany(array_map(function ($deliveryNoteId) {
                        return ['delivery_note_id' => $deliveryNoteId];
                    }, $deliveryNoteIdsArray));
                } else {
                    // Handle case where delivery note-based is true but no delivery notes provided
                    if ($isDeliveryNoteBased && empty($selectedDeliveryNotes)) {
                        throw new \Exception('For delivery note-based invoices, at least one delivery note must be provided.');
                    }
                }

                $items = collect($request->items);
                
                // Reduce stock for all items (skip if delivery note-based and stock update is disabled)
                if (!$skipStockUpdate) {
                    // Log stock reduction
                    Log::info('Sale Invoice Stock Reduction', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'invoice_for' => $request->invoice_for,
                        'items_count' => $items->count(),
                        'items_details' => $items->toArray(),
                        'skip_stock_update' => $skipStockUpdate,
                        'timestamp' => now()->toISOString()
                    ]);
                    
                    $this->reduceStockForItems($items->toArray(), $request->invoice_for);
                }
                
                $invoiceAmount = 0;
                $totalWithoutTax = 0;
                $totalTaxAmount = 0;
                $totalCostOfGoodsSold = 0;
                $items->each(function ($item) use ($saleInvoice, $deliveryNote, &$invoiceAmount, &$totalWithoutTax, &$totalCostOfGoodsSold, &$totalTaxAmount, $rawMaterialAccount, $finishGoodAccount, $costOfGoodSoldFinishedAccount, $costOfGoodSoldRawMaterialAccount, $isDeliveryNoteBased, $skipStockUpdate, $deliveryNoteIdsArray) {
                    // Resolve IDs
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

                    // Validate production_id exists before inserting (foreign key constraint)
                    $productionId = $item['production_id'] ?? null;
                    if ($productionId && !Production::withoutGlobalScopes()->where('id', $productionId)->exists()) {
                        Log::warning('Production ID does not exist, setting to NULL', [
                            'production_id' => $productionId,
                            'batch_number' => $item['batch_number'] ?? null
                        ]);
                        $productionId = null;
                    }
                    
                    // Validate filling_id exists before inserting (foreign key constraint)
                    $fillingId = $item['filling_id'] ?? null;
                    if ($fillingId && !Filling::withoutGlobalScopes()->where('id', $fillingId)->exists()) {
                        Log::warning('Filling ID does not exist, setting to NULL', [
                            'filling_id' => $fillingId,
                            'batch_number' => $item['batch_number'] ?? null
                        ]);
                        $fillingId = null;
                    }
                    
                    $saleInvoice->saleInvoiceItems()->create([
                        'product_assembly_id' => $productAssemblyId,
                        'formulation_id' => $formulationId,
                        'raw_product_id' => $item['raw_product_id'] ?? null,
                        'filling_id' => $fillingId,
                        'production_id' => $productionId,
                        'batch_numbers' => $item['batch_number'] ?? null,
                        'description' => $item['description'],
                        'capacity' => $item['capacity'] ?? 0,
                        'quantity' => $item['quantity'] ?? 0,
                        'delivered_quantity' => $item['delivered_quantity'] ?? 0,
                        'discount_amount' => $item['discount_amount'] ?? 0,
                        'discount_type' => $item['discount_type'] ?? 'fixed',
                        'discount_value' => $item['discount_value'] ?? 0,
                        'sale_price' => $item['sale_price'] ?? 0,
                        'tax_category_id' => $item['tax_category_id'] ?? null,
                        'tax_rate' => $item['tax_rate'] ?? 0,
                        'tax_amount' => $item['tax_amount'] ?? 0,
                        'grand_total' => $item['grand_total'] ?? 0,
                    ]);

                    // Only create delivery note items for non-delivery-note-based invoices
                    if (!$isDeliveryNoteBased && isset($deliveryNote)) {
                        $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->create([
                            'product_assembly_id' => $productAssemblyId,
                            'formulation_id' => $formulationId,
                            'batch_number' => $item['batch_number'] ?? null,
                            'raw_product_id' => $item['raw_product_id'] ?? null,
                            'description' => $item['description'] ?? null,
                            'capacity' => $item['capacity'] ?? 0,
                            'quantity' => $item['quantity'] ?? 0,
                            'delivered_quantity' => $item['delivered_quantity'] ?? 0,
                            'sale_price' => $item['sale_price'] ?? 0,
                            'tax_category_id' => $item['tax_category_id'] ?? null,
                            'tax_rate' => $item['tax_rate'] ?? 0,
                            'tax_amount' => $item['tax_amount'] ?? 0,
                            'grand_total' => $item['grand_total'] ?? 0,
                        ]);
                    }


                    $totalWithoutTax += (($item['sale_price'] ?? 0) * ($item['delivered_quantity'] ?? 0)) - ($item['discount_amount'] ?? 0);
                    $totalTaxAmount += $item['tax_amount'] ?? 0;
                    $invoiceAmount += $item['grand_total'] ?? 0;

                    // Process COGS and inventory for finished goods
                    if ($saleInvoice->invoice_for == 1) {
                        if (isset($item['raw_product_id']) && $item['raw_product_id']) {
                            $rawProductDetails = RawProduct::query()->find($item['raw_product_id']);
                            if ($rawProductDetails) {
                                $valuationPrice = getValuatedUnitPrice($rawProductDetails->id, 'opening_price');
                                $itemCost = $valuationPrice * ($item['delivered_quantity'] ?? 0);

                                if (isset($item['product_assembly_id']) && $item['product_assembly_id']) {
                                    $productAssembly = ProductAssembly::query()->find($item['product_assembly_id']);
                                    if ($productAssembly) {
                                        $formulaCost = $productAssembly->productAssemblyItems->sum('total');
                                        $itemCost = (($formulaCost * ($item['capacity'] ?? 0)) + $valuationPrice) * ($item['delivered_quantity'] ?? 0);
                                    }
                                }

                                $totalCostOfGoodsSold += $itemCost;

                                // Credit Finish Goods Account
                                $this->doAccountTransaction(
                                    $finishGoodAccount->account_id,
                                    $finishGoodAccount->decrease,
                                    'Finished goods sold',
                                    $itemCost,
                                    'sale_invoice',
                                    SaleInvoice::class,
                                    $saleInvoice->id
                                );

                                // Debit COGS Account (Finished Goods)
                                $this->doAccountTransaction(
                                    $costOfGoodSoldFinishedAccount->account_id,
                                    $costOfGoodSoldFinishedAccount->increase,
                                    'Cost of goods sold - finished goods',
                                    $itemCost,
                                    'sale_invoice',
                                    SaleInvoice::class,
                                    $saleInvoice->id
                                );
                            }
                        }
                    }
                    // Process COGS and inventory for raw materials
                    elseif ($saleInvoice->invoice_for == 2) {
                        if (isset($item['raw_product_id']) && $item['raw_product_id']) {
                            $rawProductDetails = RawProduct::query()->find($item['raw_product_id']);
                            if ($rawProductDetails) {
                                $valuationPrice = getValuatedUnitPrice($rawProductDetails->id, 'opening_price');
                                $itemCost = $valuationPrice * ($item['delivered_quantity'] ?? 0);
                                $totalCostOfGoodsSold += $itemCost;

                                // Credit Raw Material Account
                                $this->doAccountTransaction(
                                    $rawMaterialAccount->account_id,
                                    $rawMaterialAccount->decrease,
                                    'Raw material sold',
                                    $itemCost,
                                    'sale_invoice',
                                    SaleInvoice::class,
                                    $saleInvoice->id
                                );

                                // Debit COGS Account (Raw Materials)
                                $this->doAccountTransaction(
                                    $costOfGoodSoldRawMaterialAccount->account_id,
                                    $costOfGoodSoldRawMaterialAccount->increase,
                                    'Cost of goods sold - raw material',
                                    $itemCost,
                                    'sale_invoice',
                                    SaleInvoice::class,
                                    $saleInvoice->id
                                );
                            }
                        }
                    } elseif ($saleInvoice->invoice_for == 3) {
                        $totalCostOfGoodsSold += $item['sub_total'] ?? 0;
                    }

                });

                // Apply overall discount if enabled
                if ($request->is_overall_discount == 1 && $request->discount_amount > 0) {
                    $invoiceAmount -= $request->discount_amount;
                }

                $saleInvoice->update([
                    'total_amount' => $invoiceAmount,
                ]);

                // Update the sale order with the sale invoice ID
                $this->updateSaleOrderWithInvoice($request->sale_order_id, $saleInvoice->id);

                // Check and update sale order status if this invoice is linked to a sale order
                if ($request->sale_order_id) {
                    $saleOrder = SaleOrder::find($request->sale_order_id);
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

                // Handle accounting transactions based on delivery note mode
                if (!$skipAccountingTransaction) {
                    // Log accounting transaction start
                    Log::info('Sale Invoice Accounting Transactions Started', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'invoice_amount' => $invoiceAmount,
                        'total_without_tax' => $totalWithoutTax,
                        'total_tax_amount' => $totalTaxAmount,
                        'total_cost_of_goods_sold' => $totalCostOfGoodsSold,
                        'skip_accounting_transaction' => $skipAccountingTransaction,
                        'is_delivery_note_based' => $isDeliveryNoteBased,
                        'timestamp' => now()->toISOString()
                    ]);

                    // ═══════════════════════════════════════════════════════════════
                    // SALES INVOICE POSTED - Following Standard Business Flow
                    // ═══════════════════════════════════════════════════════════════

                    // 1. Debit: Accounts Receivable (Net + VAT)
                    Log::info('Sale Invoice Accounts Receivable Transaction', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'account_id' => $accountReceivable->account_id,
                        'transaction_type' => 'accounts_receivable',
                        'amount' => $invoiceAmount,
                        'total_invoice_amount' => $invoiceAmount,
                        'timestamp' => now()->toISOString()
                    ]);

                    $this->doAccountTransaction(
                        $accountReceivable->account_id,
                        $accountReceivable->increase,
                        'Sale invoice receivable amount debited',
                        $invoiceAmount,
                        'sale_invoice',
                        SaleInvoice::class,
                        $saleInvoice->id
                    );

                    // 2. Credit: Un-Billed A/R (for delivery note-based invoices)
                    if ($isDeliveryNoteBased && $deliveryNote) {
                        $this->doAccountTransaction(
                            $unBilledReceivableAccount->account_id,
                            $unBilledReceivableAccount->decrease,
                            'Un-billed receivable reversed on invoice',
                            $totalWithoutTax - $request->get('discount_amount', 0),
                            'sale_invoice',
                            SaleInvoice::class,
                            sourceId: $saleInvoice->id
                        );
                    }

                    // 3. Credit: VAT Output
                    Log::info('Sale Invoice VAT Output Transaction', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'account_id' => $vatOutputAccount->account_id,
                        'transaction_type' => 'vat_output',
                        'amount' => $totalTaxAmount,
                        'total_tax_amount' => $totalTaxAmount,
                        'timestamp' => now()->toISOString()
                    ]);

                    $this->doAccountTransaction(
                        $vatOutputAccount->account_id,
                        $vatOutputAccount->increase,
                        'Sale invoice payable vat credited',
                        $totalTaxAmount,
                        'sale_invoice',
                        SaleInvoice::class,
                        $saleInvoice->id
                    );

                    // ═══════════════════════════════════════════════════════════════
                    // REVENUE & COST RECOGNITION
                    // ═══════════════════════════════════════════════════════════════

                    // 4. Debit: Unearned Income (for delivery note-based invoices)
                    if ($isDeliveryNoteBased && $deliveryNote) {
                        $this->doAccountTransaction(
                            $unEarnedIncomeAccount->account_id,
                            $unEarnedIncomeAccount->decrease,
                            'Unearned income to earned income',
                            $totalWithoutTax - $request->get('discount_amount', 0),
                            'sale_invoice',
                            SaleInvoice::class,
                            sourceId: $saleInvoice->id
                        );
                    }

                    // 5. Credit: Income from Sales
                    Log::info('Sale Invoice Sales Income Transaction', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'account_id' => $salesIncomeAccount->account_id,
                        'transaction_type' => 'sales_income',
                        'amount' => $totalWithoutTax - $request->get('discount_amount', 0),
                        'total_without_tax' => $totalWithoutTax,
                        'discount_amount' => $request->get('discount_amount', 0),
                        'timestamp' => now()->toISOString()
                    ]);

                    $this->doAccountTransaction(
                        $salesIncomeAccount->account_id,
                        $salesIncomeAccount->increase,
                        'Income from sale account credited',
                        $totalWithoutTax - $request->get('discount_amount', 0),
                        'sale_invoice',
                        SaleInvoice::class,
                        $saleInvoice->id
                    );

                    // 6. Debit: Cost of Goods Sold + Credit: Inventory - Finished Goods
                    // (Already handled in items loop above - lines 617-690)
                    Log::info('Sale Invoice COGS Recognition', [
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'total_cost_of_goods_sold' => $totalCostOfGoodsSold,
                        'invoice_for' => $request->invoice_for,
                        'timestamp' => now()->toISOString()
                    ]);
                }
                
                
                
                // Update the quotation with the sale_invoice_id if a quotation was used
                if ($quotationId) {
                    Quotation::where('id', $quotationId)->update([
                        'sale_invoice_id' => $saleInvoice->id
                    ]);
                }
                
                // Log successful sale invoice creation
                Log::info('Sale Invoice Created Successfully', [
                    'sale_invoice_id' => $saleInvoice->id,
                    'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                    'total_amount' => $saleInvoice->total_amount,
                    'total_items' => $saleInvoice->saleInvoiceItems->count(),
                    'customer_id' => $saleInvoice->customer_id,
                    'salesman_id' => $saleInvoice->salesman_id,
                    'is_credit_invoice' => $saleInvoice->is_credit_invoice,
                    'is_delivery_note_based' => $isDeliveryNoteBased,
                    'timestamp' => now()->toISOString()
                ]);
                
                // Save logistics items if provided
                if ($request->has('logistics_items') && is_array($request->logistics_items)) {
                    foreach ($request->logistics_items as $logisticsItem) {
                        $saleInvoice->logisticsPayments()->create([
                            'description' => $logisticsItem['description'],
                            'quantity' => $logisticsItem['quantity'] ?? 1,
                            'unit_price' => $logisticsItem['unit_price'] ?? 0,
                            'total_cost' => $logisticsItem['total_cost'] ?? 0,
                        ]);
                    }
                    
                    Log::info('Logistics Items Created for Sale Invoice', [
                        'sale_invoice_id' => $saleInvoice->id,
                        'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                        'logistics_items_count' => count($request->logistics_items),
                        'logistics_total_cost' => $request->logistics_total_cost ?? 0
                    ]);
                }
                
                return $saleInvoice;
            },
            'Sale invoice created successfully',
            'Failed to create sale invoice'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(SaleInvoice $saleInvoice)
    {
        return $this->doDBTransaction(
            function () use ($saleInvoice) {
                return SaleInvoice::with([
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCity',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                    'customer', 
                    'contactPerson', 
                    'salesman',
                    'saleOrder',
                    'quotation',
                    'saleInvoiceItems.productAssembly',
                    'saleInvoiceItems.rawProduct',
                    'saleInvoiceItems.taxCategory',
                    'saleInvoiceItems'
                ])
                ->where('id', $saleInvoice->id)
                ->first();
            },
            'Sale invoice retrieved successfully',
            'Failed to retrieve sale invoice'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SaleInvoice $saleInvoice)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, SaleInvoice $saleInvoice)
    {
        $request->validate([
            'invoice_for' => 'required|in:1,2,3',
            'sale_invoice_code' => 'required|string',
            'quotation_id' => 'nullable|exists:quotations,id',
            'sale_order_id' => 'nullable|exists:sale_orders,id',
            'po_number' => 'nullable',
            'is_credit_invoice' => 'nullable|in:0,1',
            'is_proforma_invoice' => 'required|in:0,1',
            'is_overall_discount' => 'required|in:0,1',
            'discount_amount' => 'nullable|numeric',
            'invoice_date' => 'required|date|date_format:Y-m-d',
            'salesman_id' => 'required|exists:users,id',
            'payment_terms' => 'nullable',
            'due_date' => 'nullable|date|date_format:Y-m-d',
            'customer_type' => 'required|in:walk-in,existing',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'customer_id' => 'required_if:customer_type,existing|exists:customers,id',
            'contact_person_id' => 'required_if:customer_type,existing|exists:contact_persons,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|exists:sale_invoice_items,id',
            'items.*.description' => 'nullable|string',
            'items.*.product_assembly_id' => 'nullable|exists:product_assemblies,id,deleted_at,NULL',
            'items.*.raw_product_id' => 'nullable|exists:raw_products,id,deleted_at,NULL',
            'items.*.capacity' => 'nullable|numeric',
            'items.*.quantity' => 'required|numeric',
            'items.*.delivered_quantity' => 'required|numeric',
            'items.*.sale_price' => 'required|numeric',
            'items.*.discount_amount' => 'nullable|numeric',
            'items.*.tax_category_id' => 'required|exists:tax_categories,id',
            'items.*.tax_rate' => 'required|numeric',
            'items.*.tax_amount' => 'required|numeric',
            'items.*.grand_total' => 'required|numeric',
        ]);

        return $this->doDBTransaction(function () use ($request, $saleInvoice) {
            // Fetch the existing sale invoice with its related data
            $existingSaleInvoice = SaleInvoice::with([
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'saleInvoiceItems'
            ])->findOrFail($saleInvoice->id);
            
            // Validate stock availability for updated items
            $this->validateStockAvailabilityForUpdate($request, $existingSaleInvoice);

            // Get accounting configurations
            $unBilledReceivableAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'un_billed_receivable_account_id')
                ->firstOrFail();
                
            $unEarnedIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'un_earned_income_account_id')
                ->firstOrFail();
                
            $accountReceivable = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->firstOrFail();
                
            $vatOutputAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'vat_output_account_id')
                ->firstOrFail();
                
            $salesIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'sale_income_account_id')
                ->firstOrFail();
                
            $costOfGoodDeliveredAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_delivered_account_id')
                ->firstOrFail();
                
            $costOfGoodSoldAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_raw_material_account_id')
                ->firstOrFail();

            // Track changes for accounting and inventory updates
            $oldTotalAmount = $existingSaleInvoice->total_amount ?? 0;
            $oldTaxAmount = $existingSaleInvoice->saleInvoiceItems->sum('tax_amount') ?? 0;
            $oldTotalWithoutTax = $oldTotalAmount - $oldTaxAmount;
            $oldItems = collect($existingSaleInvoice->saleInvoiceItems)->keyBy('id')->toArray();
            
            // 1. Update the Sale Invoice
            $saleInvoice->update([
                'sale_invoice_code' => $request->sale_invoice_code,
                'invoice_date' => $request->invoice_date ? Carbon::parse($request->invoice_date)->format('Y-m-d') : now(),
                'quotation_id' => $request->quotation_id,
                'sale_order_id' => $request->sale_order_id,
                'invoice_for' => $request->invoice_for,
                'po_number' => $request->po_number,
                'is_credit_invoice' => $request->is_credit_invoice ?? 0,
                'is_proforma_invoice' => $request->is_proforma_invoice ?? 0,
                'is_overall_discount' => $request->is_overall_discount,
                'discount_amount' => $request->discount_amount ?? 0,
                'due_date' => $request->is_credit_invoice == 0 ? null : ($request->due_date ? Carbon::parse($request->due_date)->format('Y-m-d') : null),
                'payment_terms' => $request->is_credit_invoice == 0 ? null : $request->payment_terms,
                'customer_id' => $request->customer_id ?? null,
                'contact_person_id' => $request->contact_person_id,
                'salesman_id' => $request->salesman_id,
                'customer_type' => $request->customer_type,
                'customer_name' => $request->customer_name,
                'customer_email' => $request->customer_email,
                'customer_phone' => $request->customer_phone,
                'customer_trn' => $request->customer_trn,
                'customer_address' => $request->customer_address,
                'terms_conditions' => $request->terms_conditions,
                'no_of_revision' => DB::raw('no_of_revision + 1'),
                'is_revised' => true,
            ]);

            // 2. Update Delivery Note (first one only for simplicity)
            if ($existingSaleInvoice->deliveryNoteSaleInvoices->isNotEmpty()) {
                $deliveryNote = $existingSaleInvoice->deliveryNoteSaleInvoices->first()->deliveryNote;
                
                $deliveryNote->update([
                    'delivery_note_for' => $request->invoice_for,
                    'received_by' => $request->received_by,
                    'delivery_country_id' => $request->delivery_country_id ?: null,
                    'delivery_state_id' => $request->delivery_state_id ?: null,
                    'delivery_city_id' => $request->delivery_city_id ?: null,
                    'delivery_address' => $request->delivery_address,
                    'delivery_zip_code' => $request->delivery_zip_code,
                    'shipping_terms' => $request->shipping_terms,
                    'shipping_method' => $request->shipping_method,
                    'delivery_due_date' => $request->due_date ? Carbon::parse($request->due_date)->format('Y-m-d') : Carbon::now()->format('Y-m-d'),
                    'customer_type' => $request->customer_type,
                    'customer_name' => $request->customer_name,
                    'customer_email' => $request->customer_email,
                    'customer_phone' => $request->customer_phone,
                    'customer_trn' => $request->customer_trn,
                    'customer_address' => $request->customer_address,
                    'customer_id' => $request->customer_id ?? null,
                    'contact_person_id' => $request->contact_person_id ?? null,
                    'salesman_id' => $request->salesman_id ?? null,
                    'terms_conditions' => $request->terms_conditions ?? null,
                    'no_of_revision' => DB::raw('no_of_revision + 1'),
                    'is_revised' => true,
                ]);
                
                // Create mapping of old delivery note items
                $deliveryNoteItems = $deliveryNote->deliveryNoteItems->keyBy('id');
                $deliveryNoteItemsMapping = [];
                
                // Map old sale invoice items to delivery note items - use product IDs for matching
                foreach ($existingSaleInvoice->saleInvoiceItems as $oldItem) {
                    // Find matching delivery note item based on product IDs first
                    foreach ($deliveryNoteItems as $dnItem) {
                        // Match by product assembly ID or raw product ID
                        if (
                            // Both have matching product assembly IDs (if set)
                            ($oldItem->product_assembly_id && $dnItem->product_assembly_id && 
                             $dnItem->product_assembly_id == $oldItem->product_assembly_id) || 
                            // Both have matching raw product IDs (if set)
                            ($oldItem->raw_product_id && $dnItem->raw_product_id && 
                             $dnItem->raw_product_id == $oldItem->raw_product_id) ||
                            // Both have matching descriptions (for miscellaneous items)
                            ($oldItem->description && $dnItem->description && 
                             $dnItem->description == $oldItem->description)
                        ) {
                            $deliveryNoteItemsMapping[$oldItem->id] = $dnItem->id;
                            break;
                        }
                    }
                }
            }

            // 3. Process items - update existing ones and create new ones
            $existingItemIds = $existingSaleInvoice->saleInvoiceItems->pluck('id')->toArray();
            $receivedItemIds = collect($request->items)->pluck('id')->filter()->toArray();
            
            // Delete removed items
            $toDelete = array_diff($existingItemIds, $receivedItemIds);
            if (!empty($toDelete)) {
                foreach ($toDelete as $deleteId) {
                    // Revert stock for deleted items
                    $deletedItem = $oldItems[$deleteId] ?? null;
                    if ($deletedItem) {
                        // Revert stock changes based on item type
                        if ($saleInvoice->invoice_for == 1 && $deletedItem['product_assembly_id']) {
                            // Adjust finished goods stock
                            $this->adjustFinishedGoodsStock(
                                $deletedItem['product_assembly_id'], 
                                $deletedItem['raw_product_id'] ?? null, 
                                $deletedItem['delivered_quantity'],
                                $deletedItem['batch_number'] ?? null
                            );
                        } elseif ($saleInvoice->invoice_for == 2 && $deletedItem['raw_product_id']) {
                            // Adjust raw material stock
                            $this->adjustRawMaterialStock($deletedItem['raw_product_id'], $deletedItem['delivered_quantity']);
                        }
                        
                        // Delete corresponding delivery note item if exists
                        if (isset($deliveryNoteItemsMapping[$deleteId])) {
                            $dnItemId = $deliveryNoteItemsMapping[$deleteId];
                            $deliveryNoteItem = DeliveryNoteItem::find($dnItemId);
                            if ($deliveryNoteItem) {
                                $deliveryNoteItem->delete();
                            }
                        }
                    }
                }
                // Delete the sale invoice items
                \App\Models\Sale\SaleInvoiceItem::destroy($toDelete);
            }

            // Initialize totals for new invoice
            $invoiceAmount = 0;
            $totalWithoutTax = 0;
            $totalTaxAmount = 0;
            $totalCostOfGoodsSold = 0;

            // Update or create items
            foreach ($request->items as $item) {
                // Resolve IDs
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
                    'sale_invoice_id' => $saleInvoice->id,
                    'product_assembly_id' => $productAssemblyId,
                    'formulation_id' => $formulationId,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'capacity' => $item['capacity'] ?? 0,
                    'quantity' => $item['quantity'] ?? 0,
                    'delivered_quantity' => $item['delivered_quantity'] ?? 0,
                    'discount_amount' => $item['discount_amount'] ?? 0,
                    'sale_price' => $item['sale_price'] ?? 0,
                    'tax_category_id' => $item['tax_category_id'] ?? null,
                    'tax_rate' => $item['tax_rate'] ?? 0,
                    'tax_amount' => $item['tax_amount'] ?? 0,
                    'grand_total' => $item['grand_total'] ?? 0,
                ];

                if (!empty($item['id'])) {
                    // Update existing item
                    $oldItem = $oldItems[$item['id']] ?? null;
                    $saleInvoiceItem = \App\Models\Sale\SaleInvoiceItem::findOrFail($item['id']);
                    $saleInvoiceItem->update($itemData);
                    
                    // Update corresponding delivery note item if it exists
                    if (isset($deliveryNoteItemsMapping[$item['id']])) {
                        $deliveryNoteItem = DeliveryNoteItem::find($deliveryNoteItemsMapping[$item['id']]);
                        if ($deliveryNoteItem) {
                            $deliveryNoteItem->update([
                                'product_assembly_id' => $productAssemblyId,
                                'formulation_id' => $formulationId,
                                'raw_product_id' => $item['raw_product_id'] ?? null,
                                'description' => $item['description'] ?? null,
                                'capacity' => $item['capacity'] ?? 0,
                                'quantity' => $item['quantity'] ?? 0,
                                'delivered_quantity' => $item['delivered_quantity'] ?? 0,
                                'sale_price' => $item['sale_price'] ?? 0,
                                'tax_category_id' => $item['tax_category_id'] ?? null,
                                'tax_rate' => $item['tax_rate'] ?? 0,
                                'tax_amount' => $item['tax_amount'] ?? 0,
                                'grand_total' => $item['grand_total'] ?? 0,
                            ]);
                        }
                    }
                    
                    // Handle stock adjustments for quantity changes
                    if ($oldItem && $oldItem['delivered_quantity'] != $item['delivered_quantity']) {
                        $quantityDiff = $item['delivered_quantity'] - $oldItem['delivered_quantity'];
                        
                        if ($saleInvoice->invoice_for == 1 && $item['product_assembly_id']) {
                            // Adjust finished goods stock
                            $this->adjustFinishedGoodsStock(
                                $item['product_assembly_id'], 
                                $item['raw_product_id'] ?? null, 
                                -$quantityDiff,
                                $item['batch_number'] ?? null
                            );
                        } elseif ($saleInvoice->invoice_for == 2 && $item['raw_product_id']) {
                            // Adjust raw material stock
                            $this->adjustRawMaterialStock($item['raw_product_id'], -$quantityDiff);
                        }
                    }
                } else {
                    // Create new item
                    $saleInvoiceItem = $saleInvoice->saleInvoiceItems()->create($itemData);
                    
                    // Create corresponding delivery note item
                    if (isset($deliveryNote)) {
                        $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->create([
                            'product_assembly_id' => $item['product_assembly_id'] ?? null,
                            'raw_product_id' => $item['raw_product_id'] ?? null,
                            'description' => $item['description'] ?? null,
                            'capacity' => $item['capacity'] ?? 0,
                            'quantity' => $item['quantity'] ?? 0,
                            'delivered_quantity' => $item['delivered_quantity'] ?? 0,
                            'sale_price' => $item['sale_price'] ?? 0,
                            'tax_category_id' => $item['tax_category_id'] ?? null,
                            'tax_rate' => $item['tax_rate'] ?? 0,
                            'tax_amount' => $item['tax_amount'] ?? 0,
                            'grand_total' => $item['grand_total'] ?? 0,
                        ]);
                    }
                    
                    // Adjust stock for new items
                    if ($saleInvoice->invoice_for == 1 && $item['product_assembly_id']) {
                        // Adjust finished goods stock
                        $this->adjustFinishedGoodsStock(
                            $item['product_assembly_id'], 
                            $item['raw_product_id'] ?? null, 
                            -$item['delivered_quantity'],
                            $item['batch_number'] ?? null
                        );
                    } elseif ($saleInvoice->invoice_for == 2 && $item['raw_product_id']) {
                        // Adjust raw material stock
                        $this->adjustRawMaterialStock($item['raw_product_id'], -$item['delivered_quantity']);
                    }
                }

                // Calculate totals for the invoice
                $itemSubtotal = ($item['sale_price'] * $item['delivered_quantity']) - ($item['discount_amount'] ?? 0);
                $totalWithoutTax += $itemSubtotal;
                $totalTaxAmount += $item['tax_amount'] ?? 0;
                $invoiceAmount += $item['grand_total'] ?? 0;
                
                // Calculate cost of goods sold
                if ($saleInvoice->invoice_for == 1 && $item['product_assembly_id']) {
                    $productAssembly = ProductAssembly::find($item['product_assembly_id']);
                    if ($productAssembly) {
                        $formulaCost = $productAssembly->productAssemblyItems->sum('total');
                        $totalCostOfGoodsSold += $formulaCost * $item['delivered_quantity'];
                    }
                } elseif ($saleInvoice->invoice_for == 2 && $item['raw_product_id']) {
                    $rawProduct = RawProduct::find($item['raw_product_id']);
                    if ($rawProduct) {
                        $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                        $totalCostOfGoodsSold += $valuationPrice * $item['delivered_quantity'];
                    }
                } elseif ($saleInvoice->invoice_for == 3) {
                    // For miscellaneous items
                    $totalCostOfGoodsSold += $itemSubtotal;
                }
            }

            // Apply overall discount if enabled
            if ($request->is_overall_discount == 1 && $request->discount_amount > 0) {
                $invoiceAmount -= $request->discount_amount;
            }

            // Update the total amount on the sale invoice
            $saleInvoice->update(['total_amount' => $invoiceAmount]);

            // 4. Update Accounting Transactions
            // Calculate adjustments
            $amountDiff = $invoiceAmount - $oldTotalAmount;
            $taxDiff = $totalTaxAmount - $oldTaxAmount;
            $withoutTaxDiff = $totalWithoutTax - $oldTotalWithoutTax;
            
            if ($amountDiff != 0) {
                // Reverse old transaction entries (simplified approach)
                // In a real-world scenario, you might want to keep history and create adjustment entries
                
                // Delete old transactions
                \App\Models\Finance\AccountTransaction::where('source_type', SaleInvoice::class)
                    ->where('source_id', $saleInvoice->id)
                    ->delete();
                
                // Create new transactions
                
                // Cost of goods sold transactions
                $this->doAccountTransaction(
                    $costOfGoodDeliveredAccount->account_id,
                    $costOfGoodDeliveredAccount->decrease,
                    'Cost of goods sold (Delivered) account credited (updated)',
                    $totalCostOfGoodsSold,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                $this->doAccountTransaction(
                    $costOfGoodSoldAccount->account_id,
                    $costOfGoodSoldAccount->increase,
                    'Cost of goods sold (Raw Material) account debited (updated)',
                    $totalCostOfGoodsSold,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                // Un-billed and un-earned account transactions
                $this->doAccountTransaction(
                    $unBilledReceivableAccount->account_id,
                    $unBilledReceivableAccount->decrease,
                    'Un-billed receivable amount credited (updated)',
                    $totalWithoutTax,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                $this->doAccountTransaction(
                    $unEarnedIncomeAccount->account_id,
                    $unEarnedIncomeAccount->decrease,
                    'Un earned income account credited (updated)',
                    $totalWithoutTax,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                // Sales income transaction
                $this->doAccountTransaction(
                    $salesIncomeAccount->account_id,
                    $salesIncomeAccount->increase,
                    'Income from sale account credited (updated)',
                    $totalWithoutTax,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                // Accounts receivable transaction
                $this->doAccountTransaction(
                    $accountReceivable->account_id,
                    $accountReceivable->increase,
                    'Sale invoice receivable amount debited (updated)',
                    $invoiceAmount,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );

                // VAT output transaction
                $this->doAccountTransaction(
                    $vatOutputAccount->account_id,
                    $vatOutputAccount->increase,
                    'Sale invoice payable vat credited (updated)',
                    $totalTaxAmount,
                    'sale_invoice',
                    SaleInvoice::class,
                    $saleInvoice->id
                );
            }

            // Return the updated sale invoice with related data
            return SaleInvoice::with([
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCity',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'customer', 
                'contactPerson', 
                'salesman',
                'saleOrder',
                'quotation',
                'saleInvoiceItems.productAssembly.colorCode',
                'saleInvoiceItems.rawProduct',
                'saleInvoiceItems.taxCategory'
            ])->findOrFail($saleInvoice->id);
        }, 'Sale invoice updated successfully', 'Failed to update sale invoice');
    }
    
    /**
     * Validate stock availability for sale invoice items
     */
    private function validateStockAvailability($request)
    {
        if (!isset($request->items) || !is_array($request->items)) {
            return;
        }

        foreach ($request->items as $index => $item) {
            $quantity = $item['delivered_quantity'] ?? $item['quantity'] ?? 0;
            
            if ($quantity <= 0) {
                continue;
            }

            // Check stock based on invoice type
            if ($request->invoice_for == 1) {
                // Finished goods - use batch-specific validation if available
                // Frontend sends available_stock from batch selection, use that for validation
                if (isset($item['available_stock']) && $item['available_stock'] !== null) {
                    // Use frontend-provided available_stock for validation
                    $stock = $item['available_stock'];
                } else {
                    // Fallback to database query - use batch_number as primary identifier
                    $stockQuery = ProductStock::withoutGlobalScopes()
                        ->where('stock_type', 'finish_goods');
                    
                    // Use batch_number as primary identifier (most reliable for multi-batch selection)
                    if (isset($item['batch_number']) && $item['batch_number']) {
                        $stockQuery->where('batch_number', $item['batch_number']);
                    }
                    
                    // Use production_id for additional precision
                    if (isset($item['production_id']) && $item['production_id']) {
                        $stockQuery->where('production_id', $item['production_id']);
                    }
                    
                    $stock = $stockQuery->sum('quantity');
                }

                if ($stock < $quantity) {
                    // Get product name from formulation (stored in product_assemblies table)
                    $productAssemblyId = $item['product_assembly_id'] ?? $item['formulation_id'] ?? null;
                    $formulation = $productAssemblyId ? Formulation::find($productAssemblyId) : null;
                    $productName = $formulation ? $formulation->formula_name : 'Unknown Product';
                    
                    $batchInfo = isset($item['batch_number']) ? " (Batch: {$item['batch_number']})" : '';
                    
                    // Return proper JSON response instead of throwing exception
                    return response()->json([
                        'success' => false,
                        'message' => "Insufficient stock for finished product '{$productName}'{$batchInfo}. Available: {$stock}, Required: {$quantity}",
                        'errors' => [
                            'items.' . $index => [
                                "Insufficient stock for finished product '{$productName}'{$batchInfo}. Available: {$stock}, Required: {$quantity}"
                            ]
                        ]
                    ], 422);
                }
            } elseif ($request->invoice_for == 2 && isset($item['raw_product_id'])) {
                // Raw materials
                $stock = ProductStock::where([
                    'stock_type' => 'raw_product',
                    'raw_product_id' => $item['raw_product_id']
                ])->sum('quantity');

                Log::info('Raw product stock:', ['stock' => $stock, 'quantity' => $quantity]);

                if ($stock < $quantity) {
                    $product = RawProduct::find($item['raw_product_id']);
                    $productName = $product ? $product->title : 'Unknown Product';
                    // Return proper JSON response instead of throwing exception
                    return response()->json([
                        'success' => false,
                        'message' => "Insufficient stock for raw material '{$productName}'. Available: {$stock}, Required: {$quantity}",
                        'errors' => [
                            'items.' . $index => [
                                "Insufficient stock for raw material '{$productName}'. Available: {$stock}, Required: {$quantity}"
                            ]
                        ]
                    ], 422);
                }
            }
            // Note: Miscellaneous items (invoice_for == 3) don't require stock validation
        }
    }

    /**
     * Validate stock availability when converting sale order to invoice
     */
    private function validateStockAvailabilityForConversion($request, $invoiceFor)
    {
        if (!isset($request->items) || !is_array($request->items)) {
            return;
        }

        foreach ($request->items as $index => $item) {
            $quantity = $item['delivered_quantity'] ?? 0;
            
            if ($quantity <= 0) {
                continue;
            }

            // Get product IDs from item data
            $productAssemblyId = $item['product_assembly_id'] ?? null;
            $rawProductId = $item['raw_product_id'] ?? null;

            // Check stock based on invoice type
            if ($invoiceFor == 1 && $productAssemblyId && $rawProductId) {
                // Finished goods
                $stock = ProductStock::where([
                    'stock_type' => 'finish_goods',
                    'product_assembly_id' => $productAssemblyId,
                    'raw_product_id' => $rawProductId
                ])->sum('quantity');

                if ($stock < $quantity) {
                    $product = ProductAssembly::find($productAssemblyId);
                    $productName = $product ? $product->formula_name : 'Unknown Product';
                    throw new \Exception("Insufficient stock for finished product '{$productName}'. Available: {$stock}, Required: {$quantity}");
                }
            } elseif ($invoiceFor == 2 && $rawProductId) {
                // Raw materials
                $stock = ProductStock::where([
                    'stock_type' => 'raw_product',
                    'raw_product_id' => $rawProductId
                ])->sum('quantity');

                if ($stock < $quantity) {
                    $product = RawProduct::find($rawProductId);
                    $productName = $product ? $product->title : 'Unknown Product';
                    throw new \Exception("Insufficient stock for raw material '{$productName}'. Available: {$stock}, Required: {$quantity}");
                }
            }
            // Note: Miscellaneous items (invoice_for == 3) don't require stock validation
        }
    }

    /**
     * Validate stock availability when updating existing sale invoice
     */
    private function validateStockAvailabilityForUpdate($request, $existingSaleInvoice)
    {
        if (!isset($request->items) || !is_array($request->items)) {
            return;
        }

        // Create a mapping of existing items by their ID for easy lookup
        $existingItems = collect($existingSaleInvoice->saleInvoiceItems)->keyBy('id');
        
        foreach ($request->items as $index => $item) {
            $quantity = $item['delivered_quantity'] ?? $item['quantity'] ?? 0;
            
            if ($quantity <= 0) {
                continue;
            }

            // Check if this is an existing item being updated or a new item
            $existingItem = null;
            if (isset($item['id']) && $item['id']) {
                $existingItem = $existingItems->get($item['id']);
            }

            // Calculate the actual quantity change
            // For new items, the full quantity is needed
            // For existing items, only the difference (increase) needs to be checked
            $quantityChange = $quantity;
            if ($existingItem) {
                $quantityChange = $quantity - $existingItem->delivered_quantity;
                // If quantity is being reduced, no stock validation needed
                if ($quantityChange <= 0) {
                    continue;
                }
            }

            // Get product IDs from item data
            $productAssemblyId = $item['product_assembly_id'] ?? null;
            $rawProductId = $item['raw_product_id'] ?? null;

            // Check stock based on invoice type
            if ($request->invoice_for == 1 && $productAssemblyId && $rawProductId) {
                // Finished goods
                $stock = ProductStock::where([
                    'stock_type' => 'finish_goods',
                    'product_assembly_id' => $productAssemblyId,
                    'raw_product_id' => $rawProductId
                ])->sum('quantity');

                if ($stock < $quantityChange) {
                    $product = ProductAssembly::find($productAssemblyId);
                    $productName = $product ? $product->formula_name : 'Unknown Product';
                    throw new \Exception("Insufficient stock for finished product '{$productName}'. Available: {$stock}, Additional Required: {$quantityChange}");
                }
            } elseif ($request->invoice_for == 2 && $rawProductId) {
                // Raw materials
                $stock = ProductStock::where([
                    'stock_type' => 'raw_product',
                    'raw_product_id' => $rawProductId
                ])->sum('quantity');

                if ($stock < $quantityChange) {
                    $product = RawProduct::find($rawProductId);
                    $productName = $product ? $product->title : 'Unknown Product';
                    throw new \Exception("Insufficient stock for raw material '{$productName}'. Available: {$stock}, Additional Required: {$quantityChange}");
                }
            }
            // Note: Miscellaneous items (invoice_for == 3) don't require stock validation
        }
    }

    /**
     * Reduce stock for sale invoice items
     */
    private function reduceStockForItems($items, $invoiceFor)
    {
        Log::info("=== SALE INVOICE STOCK REDUCTION START ===", [
            'invoice_for' => $invoiceFor,
            'items_count' => count($items),
            'items_summary' => array_map(function($item) {
                return [
                    'product_assembly_id' => $item['product_assembly_id'] ?? $item['formulation_id'] ?? null,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'batch_number' => $item['batch_number'] ?? null,
                    'quantity' => $item['delivered_quantity'] ?? $item['quantity'] ?? 0
                ];
            }, $items)
        ]);
        
        foreach ($items as $index => $item) {
            $quantity = $item['delivered_quantity'] ?? $item['quantity'] ?? 0;
            
            if ($quantity <= 0) {
                Log::info("Skipping item with zero or negative quantity", [
                    'item_index' => $index,
                    'quantity' => $quantity
                ]);
                continue;
            }

            if ($invoiceFor == 1) {
                // Finished goods - use batch-specific deduction
                // Use product_assembly_id (formulations are stored in product_assemblies table)
                $productAssemblyId = $item['product_assembly_id'] ?? $item['formulation_id'] ?? null;
                
                Log::info("=== FINISHED GOODS STOCK DEDUCTION ===", [
                    'item_index' => $index,
                    'product_assembly_id' => $productAssemblyId,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'batch_number' => $item['batch_number'] ?? null,
                    'filling_id' => $item['filling_id'] ?? null,
                    'production_id' => $item['production_id'] ?? null,
                    'quantity_to_deduct' => $quantity,
                    'available_stock_before' => $item['available_stock'] ?? 'not_provided'
                ]);
                
                // Check available stock before deduction
                $stockBefore = null;
                if ($item['batch_number']) {
                    $stockBefore = ProductStock::withoutGlobalScopes()
                        ->where('stock_type', 'finish_goods')
                        ->where('batch_number', $item['batch_number'])
                        ->sum('quantity');
                    
                    Log::info("Stock check before deduction", [
                        'batch_number' => $item['batch_number'],
                        'stock_before' => $stockBefore,
                        'quantity_to_deduct' => $quantity,
                        'will_have_sufficient_stock' => $stockBefore >= $quantity
                    ]);
                }
                
                $this->adjustFinishedGoodsStock(
                    $productAssemblyId, 
                    $item['raw_product_id'] ?? null, 
                    -$quantity,
                    $item['batch_number'] ?? null,
                    $item['filling_id'] ?? null,
                    $item['production_id'] ?? null
                );
                
                // Check stock after deduction
                $stockAfter = null;
                if ($item['batch_number']) {
                    $stockAfter = ProductStock::withoutGlobalScopes()
                        ->where('stock_type', 'finish_goods')
                        ->where('batch_number', $item['batch_number'])
                        ->sum('quantity');
                    
                    Log::info("Stock check after deduction", [
                        'batch_number' => $item['batch_number'],
                        'stock_before' => $stockBefore,
                        'quantity_deducted' => $quantity,
                        'stock_after' => $stockAfter,
                        'deduction_successful' => ($stockAfter == $stockBefore - $quantity)
                    ]);
                }
                
                Log::info('Finished goods stock deduction completed', [
                    'product_assembly_id' => $productAssemblyId,
                    'raw_product_id' => $item['raw_product_id'] ?? null,
                    'batch_number' => $item['batch_number'] ?? null,
                    'filling_id' => $item['filling_id'] ?? null,
                    'production_id' => $item['production_id'] ?? null,
                    'quantity_deducted' => $quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter
                ]);
            } elseif ($invoiceFor == 2 && isset($item['raw_product_id'])) {
                // Raw materials
                Log::info("=== RAW MATERIAL STOCK DEDUCTION ===", [
                    'item_index' => $index,
                    'raw_product_id' => $item['raw_product_id'],
                    'quantity_to_deduct' => $quantity
                ]);
                
                $this->adjustRawMaterialStock($item['raw_product_id'], -$quantity);
            }
            // Note: Miscellaneous items (invoice_for == 3) don't require stock adjustment
        }
        
        Log::info("=== SALE INVOICE STOCK REDUCTION COMPLETE ===");
    }

    /**
     * Helper method to adjust stock for finished goods
     * 
     * @param int|null $productAssemblyId Product Assembly ID (used to reference formulations)
     * @param int|null $rawProductId Raw product ID (filling material)
     * @param float $quantityChange Quantity to adjust (negative for deduction)
     * @param string|null $batchNumber Batch number for tracking
     * @param int|null $fillingId Filling ID for precise batch tracking
     * @param int|null $productionId Production ID for precise batch tracking
     */
    private function adjustFinishedGoodsStock($productAssemblyId, $rawProductId = null, $quantityChange = 0, $batchNumber = null, $fillingId = null, $productionId = null)
    {
        // Implement stock adjustment for finished goods
        // A negative quantityChange means reducing stock, positive means increasing
        
        // Build query with all available identifiers for precise batch matching
        $query = ProductStock::withoutGlobalScopes()->where('stock_type', 'finish_goods');
        
        // Use batch_number as primary identifier (most reliable for multi-batch selection)
        if ($batchNumber) {
            $query->where('batch_number', $batchNumber);
        }
        
        // Use production_id for additional precision
        if ($productionId) {
            $query->where('production_id', $productionId);
        }
        
        // Log the SQL query for debugging
        $sql = $query->toSql();
        $bindings = $query->getBindings();
        
        Log::info('adjustFinishedGoodsStock - Query Details', [
            'product_assembly_id' => $productAssemblyId,
            'raw_product_id' => $rawProductId,
            'batch_number' => $batchNumber,
            'production_id' => $productionId,
            'filling_id' => $fillingId,
            'quantity_change' => $quantityChange,
            'sql_query' => $sql,
            'bindings' => $bindings
        ]);
        
        // Check all matching stock records before selecting one
        $allMatchingStocks = $query->get();
        
        Log::info('adjustFinishedGoodsStock - All Matching Stock Records', [
            'matching_records_count' => $allMatchingStocks->count(),
            'matching_records' => $allMatchingStocks->map(function($s) {
                return [
                    'id' => $s->id,
                    'quantity' => $s->quantity,
                    'stock_type' => $s->stock_type,
                    'batch_number' => $s->batch_number,
                    'production_id' => $s->production_id,
                    'raw_product_id' => $s->raw_product_id,
                    'product_assembly_id' => $s->product_assembly_id
                ];
            })->toArray()
        ]);
        
        // Get the stock record - prioritize records with quantity > 0
        $stock = $query->orderByDesc('quantity')->first();
        
        Log::info('adjustFinishedGoodsStock - Selected Stock Record', [
            'product_assembly_id' => $productAssemblyId,
            'raw_product_id' => $rawProductId,
            'batch_number' => $batchNumber,
            'production_id' => $productionId,
            'filling_id' => $fillingId,
            'quantity_change' => $quantityChange,
            'stock_found' => $stock ? true : false,
            'selected_stock_id' => $stock?->id,
            'current_quantity' => $stock?->quantity ?? 0
        ]);
        
        if ($stock) {
            $newQuantity = $stock->quantity + $quantityChange;
            $stock->update([
                'quantity' => max(0, $newQuantity), // Prevent negative stock
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock',
                'no_of_revision' => $stock->no_of_revision + 1,
                'is_revised' => true
            ]);
            
            Log::info('adjustFinishedGoodsStock - Stock updated', [
                'stock_id' => $stock->id,
                'old_quantity' => $stock->quantity - $quantityChange,
                'new_quantity' => $newQuantity,
                'quantity_change' => $quantityChange
            ]);
        } else if ($quantityChange > 0) {
            // Only create new stock record if we're adding stock
            $rawProduct = $rawProductId ? RawProduct::find($rawProductId) : null;
            $newStock = ProductStock::create([
                'stock_type' => 'finish_goods',
                'product_assembly_id' => $productAssemblyId,
                'production_id' => $productionId,
                'raw_product_id' => $rawProductId,
                'batch_number' => $batchNumber,
                'unit_id' => $rawProduct?->unit_id,
                'sub_unit_id' => $rawProduct?->sub_unit_id,
                'quantity' => $quantityChange,
                'stock_status' => 'in_stock',
                'no_of_revision' => 0,
                'is_revised' => false
            ]);
            
            Log::info('adjustFinishedGoodsStock - New stock created', [
                'stock_id' => $newStock->id,
                'quantity' => $quantityChange
            ]);
        } else {
            Log::warning('adjustFinishedGoodsStock - No stock record found for deduction', [
                'product_assembly_id' => $productAssemblyId,
                'raw_product_id' => $rawProductId,
                'batch_number' => $batchNumber,
                'production_id' => $productionId,
                'quantity_change' => $quantityChange
            ]);
        }
    }
    
    /**
     * Helper method to adjust stock for raw materials
     */
    private function adjustRawMaterialStock($rawProductId, $quantityChange)
    {
        // Implement stock adjustment for raw materials
        // A negative quantityChange means reducing stock, positive means increasing
        // This would typically update a stock table or similar
       
        $stock = \App\Models\Warehouse\ProductStock::where('raw_product_id', $rawProductId)->first();
        
        if ($stock) {
            $stock->quantity += $quantityChange;
            $stock->no_of_revision = DB::raw('no_of_revision + 1');
            $stock->is_revised = true;
            $stock->save();
        } else if ($quantityChange > 0) {
            // Only create new stock record if we're adding stock
            \App\Models\Warehouse\ProductStock::create([
                'stock_type' => 'raw_product',
                'raw_product_id' => $rawProductId,
                'quantity' => $quantityChange,
                'stock_status' => 'in_stock',
                'no_of_revision' => 0,
                'is_revised' => false
            ]);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SaleInvoice $saleInvoice)
    {
        //
    }

    public function printSaleInvoices(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $saleInvoices = SaleInvoice::query()
                ->with([
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCity',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                    'customer', 
                    'contactPerson', 
                    'salesman',
                    'saleOrder',
                    'quotation',
                    'saleInvoiceItems.productAssembly.colorCode',
                    'saleInvoiceItems.rawProduct',
                    'saleInvoiceItems.taxCategory',
                    'saleInvoiceItems'
                ])
                ->whereIn('id', $request->ids)
                ->get();

            foreach ($saleInvoices as $saleInvoice) {
                $this->recordActivity($saleInvoice, 'Sale Invoice printed', EventTypeEnum::PRINTED->value);
            }
            return $saleInvoices;
        }, 'Sale invoices retrieved successfully', 'Failed to retrieve sale invoices');
    }

    public function getPendingInvoices(Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {

            $customerOpeningBalance = $customer->opening_balance;
            $pendingSaleInvoices = SaleInvoice::with(['customer', 'contactPerson', 'salesman', 'customerPayments.customerPayment'])
                ->whereIn('status', ['Pending', 'Partial'])
                ->where('customer_id', $customer->id)
                ->orderBy('created_at')
                ->get();

            $pendingInvoices = [];

            if ($customerOpeningBalance > 0) {
                $pendingInvoices[] = [
                    "id" => 0,
                    "sale_invoice_code" => "",
                    "payment_reference" => "Opening Balance",
                    "invoice_date" => null,
                    "due_date" => null,
                    "payment_terms" => null,
                    "total_amount" => $customerOpeningBalance,
                    "due_amount" => $customerOpeningBalance,
                    "received_amount" => 0,
                    "cheque_amount" => 0,
                    "cash_amount" => 0,
                    "discount_amount" => 0,
                    "sale_price" => 0,
                    "tax_rate" => 0,
                    "tax_amount" => 0,
                    "grand_total" => 0,
                ];
            }

            foreach ($pendingSaleInvoices as $pendingSaleInvoice) {

                $totalAmount = $pendingSaleInvoice->deliveryNoteSaleInvoices
                    ->flatMap(function ($invoice) {
                        return $invoice->deliveryNote->deliveryNoteItems;
                    })
                    ->reduce(function ($acc, $item) {
                        return $acc + $item->grand_total;
                    }, 0);

                
                $completedAndPartialPayments = $pendingSaleInvoice->customerPayments
                    ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL]);
                
                $dueAmount = $completedAndPartialPayments->count() > 0
                    ? $totalAmount - $completedAndPartialPayments->reduce(function ($acc, $item) {
                        return $acc + $item->received_amount;
                    }, 0)
                    : $totalAmount;

                $discountAmount = $completedAndPartialPayments->reduce(function ($acc, $item) {
                    return $acc + ($item->customerPayment ? $item->customerPayment->discount_amount : 0);
                }, 0);
                
                $creditNotes = CreditNoteSaleInvoice::query()->where('sale_invoice_id', $pendingSaleInvoice->id)->first();
                // dd($totalAmount, $dueAmount, $discountAmount);
                $returningAmount = $creditNotes ? $creditNotes->returning_amount + $creditNotes->tax_amount : 0;
                $pendingInvoices[] = [
                    "id" => $pendingSaleInvoice->id,
                    "sale_invoice_code" => $pendingSaleInvoice->sale_invoice_code,
                    "payment_reference" => $pendingSaleInvoice->payment_reference,
                    "invoice_date" => $pendingSaleInvoice->invoice_date,
                    "due_date" => $pendingSaleInvoice->due_date,
                    "payment_terms" => $pendingSaleInvoice->payment_terms,
                    "total_amount" => $totalAmount - $discountAmount,
                    "due_amount" => $dueAmount - $returningAmount,
                    "received_amount" => 0,
                    "cheque_amount" => 0,
                    "cash_amount" => 0,
                    "discount_amount_on_sale_invoice_not_items" => $pendingSaleInvoice->discount_amount,  //its not discount amount on sale invoice, its discount amount on sale invoice items
                    "is_overall_discount" => $pendingSaleInvoice->is_overall_discount,
                ];
            }

            return $pendingInvoices;
        }, 'Pending sale invoices retrieved successfully', 'Failed to retrieve pending sale invoices');
    }

    public function getSaleInvoicesByCustomer(Customer $customer)
    {
        return $this->doDBTransaction(
            function () use ($customer) {
                return SaleInvoice::with([
                    'customer', 
                    'contactPerson', 
                    'salesman', 
                    'customerPayments',
                    'saleOrder',
                    'quotation',
                    'saleInvoiceItems.productAssembly',
                    'saleInvoiceItems.rawProduct',
                    'saleInvoiceItems.taxCategory',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                    'deliveryNoteSaleInvoices.deliveryNote.deliveryCity'
                ])
                    ->where('customer_id', $customer->id)
                    ->latest()
                    ->get();
            },
            'Sale invoices retrieved successfully',
            'Failed to retrieve sale invoices'
        );
    }

    /**
     * Get sale invoices that can be used for credit notes for a specific customer
     */
    public function getSaleInvoicesForCreditNoteByCustomer(Customer $customer, Request $request)
    {
        return $this->doDBTransaction(function () use ($customer, $request) {
            // Get the invoice_for parameter (1=Finished Goods, 2=Raw Materials, 3=Miscellaneous)
            $invoiceFor = $request->query('invoice_for', null);
            
            $saleInvoices = SaleInvoice::with([
                'customer',
                'contactPerson',
                'salesman',
                'customerPayments',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'creditNoteSaleInvoice.creditNote.creditNoteItems',
                'saleInvoiceItems.productAssembly',
                'saleInvoiceItems.rawProduct',
                'saleInvoiceItems.taxCategory',
                'saleOrder',
                'quotation'
            ])
                ->where('customer_id', $customer->id)
                // Filter by invoice_for if provided
                ->when($invoiceFor !== null, function($query) use ($invoiceFor) {
                    return $query->where('invoice_for', $invoiceFor);
                })
                ->latest()
                ->get();

            $invoicesWithRemainingQuantity = $saleInvoices->map(function ($saleInvoice) {
                // Process both sale invoice items and delivery note items
                $saleInvoice->saleInvoiceItems->each(function ($saleInvoiceItem) use ($saleInvoice) {
                    $totalDeliveredQuantity = $saleInvoiceItem->delivered_quantity;
                    $totalReturnedQuantity = 0;

                    // Calculate total returned quantity from all credit notes for this item
                    if ($saleInvoice->creditNoteSaleInvoice) {
                        foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                            if ($creditNoteLink->creditNote) {
                                // For product items (both Finished Goods and Raw Materials)
                                if ($saleInvoiceItem->product_assembly_id || $saleInvoiceItem->raw_product_id) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        // Match by product assembly ID for Finished Goods
                                        if ($saleInvoiceItem->product_assembly_id && 
                                            $creditNoteItem->product_assembly_id === $saleInvoiceItem->product_assembly_id) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                        // Match by raw product ID for both Finished Goods and Raw Materials
                                        elseif ($saleInvoiceItem->raw_product_id && 
                                                $creditNoteItem->raw_product_id === $saleInvoiceItem->raw_product_id) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                                // For miscellaneous items, match by description
                                elseif ($saleInvoiceItem->description) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        if ($creditNoteItem->description === $saleInvoiceItem->description) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // Calculate remaining quantity
                    $remainingQuantity = $totalDeliveredQuantity - $totalReturnedQuantity;
                    $saleInvoiceItem->remaining_quantity = max(0, $remainingQuantity);
                });

                // Also do the same for delivery note items
                foreach ($saleInvoice->deliveryNoteSaleInvoices as $deliveryNoteSaleInvoice) {
                    foreach ($deliveryNoteSaleInvoice->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                        $totalDeliveredQuantity = $deliveryNoteItem->delivered_quantity;
                        $totalReturnedQuantity = 0;

                        if ($saleInvoice->creditNoteSaleInvoice) {
                            foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                                if ($creditNoteLink->creditNote) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        // Match by product_assembly_id or raw_product_id
                                        if (
                                            ($deliveryNoteItem->product_assembly_id && 
                                             $creditNoteItem->product_assembly_id === $deliveryNoteItem->product_assembly_id) ||
                                            ($deliveryNoteItem->raw_product_id && 
                                             $creditNoteItem->raw_product_id === $deliveryNoteItem->raw_product_id) ||
                                            ($deliveryNoteItem->description && 
                                             $creditNoteItem->description === $deliveryNoteItem->description)
                                        ) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                            }
                        }

                        $remainingQuantity = $totalDeliveredQuantity - $totalReturnedQuantity;
                        if ($remainingQuantity > 0) {
                            $deliveryNoteItem->remaining_quantity = $remainingQuantity;
                        }
                    }
                }

                return $saleInvoice;
            })->filter(function ($saleInvoice) {
                // Only include invoices that have at least one item with remaining quantity
                $hasRemainingItems = false;
                
                // Check sale invoice items
                foreach ($saleInvoice->saleInvoiceItems as $item) {
                    if (isset($item->remaining_quantity) && $item->remaining_quantity > 0) {
                        $hasRemainingItems = true;
                        break;
                    }
                }
                
                // If we didn't find any remaining items in sale invoice items, check delivery note items
                if (!$hasRemainingItems) {
                    foreach ($saleInvoice->deliveryNoteSaleInvoices as $deliveryNoteSaleInvoice) {
                        foreach ($deliveryNoteSaleInvoice->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                            if (isset($deliveryNoteItem->remaining_quantity) && $deliveryNoteItem->remaining_quantity > 0) {
                                $hasRemainingItems = true;
                                break 2;
                            }
                        }
                    }
                }
                
                return $hasRemainingItems;
            });
            
            return $invoicesWithRemainingQuantity->values()->toArray();
        }, 'Sale invoices retrieved successfully', 'Failed to retrieve sale invoices');
    }

    public function getSaleInvoicesForCommissions(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $saleInvoices = SaleInvoice::query()
                    ->whereNot('id', $request->user_id)
                    ->get();
                $data = [];
                foreach ($saleInvoices as $saleInvoice) {
                    $commissions = EmployeeCommission::query()
                        ->where('user_id', $request->user_id)
                        ->where('sale_invoice_id', $saleInvoice->id)
                        ->where('status', 'rejected')
                        ->exists();
                    if (!$commissions) {
                        $data[] = [
                            'id' => $saleInvoice->id,
                            'sale_invoice_code' => $saleInvoice->sale_invoice_code,
                            'invoice_date' => $saleInvoice->invoice_date,
                        ];
                    }
                }

                return $data;
            },
            'Sale invoice retrieved successfully',
            'Failed to retrieve sale invoice'
        );
    }

    public function convertToSaleInvoice(Request $request)
    {
        $request->validate([
            'sale_order_id' => 'required|exists:sale_orders,id',
            'invoice_date' => 'required|date|date_format:Y-m-d',
            'is_credit_invoice' => 'required|in:0,1',
            'is_proforma_invoice' => 'nullable|in:0,1',
            'items' => 'required|array|min:1',
            'items.*.delivered_quantity' => 'required|numeric|min:0',
            'items.*.sale_order_item_id' => 'nullable|exists:sale_order_items,id',
            // Validation for new items (when sale_order_item_id is null)
            'items.*.product_assembly_id' => 'nullable|exists:product_assemblies,id,deleted_at,NULL',
            'items.*.raw_product_id' => 'nullable|exists:raw_products,id,deleted_at,NULL',
            'items.*.description' => 'nullable|string',
            'items.*.capacity' => 'nullable|numeric',
            'items.*.quantity' => 'nullable|numeric',
            'items.*.discount_amount' => 'nullable|numeric',
            'items.*.sale_price' => 'nullable|numeric',
            'items.*.tax_category_id' => 'nullable|exists:tax_categories,id',
            'items.*.tax_rate' => 'nullable|numeric',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Get the sale order
            $saleOrder = SaleOrder::with([
                'customer', 
                'contactPerson', 
                'salesperson', 
                'items.rawProduct', 
                'items.productAssembly', 
                'items.taxCategory',
                'deliveryCountry',
                'deliveryState',
                'deliveryCity'
            ])->findOrFail($request->sale_order_id);

            // Validate stock availability before proceeding
            $invoiceForStock = $saleOrder->order_for;
            $this->validateStockAvailabilityForConversion($request, $invoiceForStock);

            // Check if at least one item has a delivered quantity > 0
            $hasDeliveredItems = false;
            foreach ($request->items as $item) {
                if ($item['delivered_quantity'] > 0) {
                    $hasDeliveredItems = true;
                    break;
                }
            }

            if (!$hasDeliveredItems) {
                throw new \Exception('At least one item must have a delivered quantity greater than 0.');
            }

            // Create a new sale invoice based on the sale order
            $saleInvoice = new SaleInvoice();
            $saleInvoice->sale_invoice_code = generateCode('sale_invoice')['sale_invoice'];
            $saleInvoice->invoice_date = Carbon::parse($request->invoice_date)->format('Y-m-d');
            $saleInvoice->sale_order_id = $saleOrder->id;
            $saleInvoice->quotation_id = $saleOrder->quotation_id;
            $saleInvoice->invoice_for = $saleOrder->order_for;
            $saleInvoice->po_number = $saleOrder->po_number;
            $saleInvoice->is_credit_invoice = $request->is_credit_invoice;
            $saleInvoice->is_proforma_invoice = $request->is_proforma_invoice ?? 0;
            $saleInvoice->is_overall_discount = $saleOrder->is_overall_discount ?? 0; // Set default value if null
            $saleInvoice->discount_amount = $saleOrder->discount_amount;
            $saleInvoice->payment_reference = $saleOrder->internal_document_no;
            
            // Set due date based on credit invoice status
            $saleInvoice->due_date = $request->is_credit_invoice == 1 
                ? ($saleOrder->due_date ? Carbon::parse($saleOrder->due_date)->format('Y-m-d') : Carbon::now()->addDays(30)->format('Y-m-d')) 
                : null;
                
            $saleInvoice->payment_terms = $request->is_credit_invoice == 1 ? $saleOrder->payment_terms : null;
            $saleInvoice->customer_id = $saleOrder->customer_id;
            $saleInvoice->contact_person_id = $saleOrder->contact_person_id;
            $saleInvoice->salesman_id = $saleOrder->salesperson_id;
            $saleInvoice->customer_type = 'existing';
            $saleInvoice->terms_conditions = $saleOrder->terms_conditions;
            $saleInvoice->save();

            // Create delivery note
            $deliveryNote = new DeliveryNote();
            $deliveryNote->delivery_note_code = generateCode('delivery_note')['delivery_note'];
            $deliveryNote->skip_quotation = 1;
            $deliveryNote->generation_type = 'automatic';
            $deliveryNote->delivery_note_for = $saleOrder->order_for;
            $deliveryNote->received_by = $saleOrder->received_by;
            $deliveryNote->delivery_country_id = $saleOrder->delivery_country_id;
            $deliveryNote->delivery_state_id = $saleOrder->delivery_state_id;
            $deliveryNote->delivery_city_id = $saleOrder->delivery_city_id;
            $deliveryNote->delivery_address = $saleOrder->delivery_address;
            $deliveryNote->delivery_zip_code = $saleOrder->delivery_zip_code;
            $deliveryNote->shipping_terms = $saleOrder->shipping_terms;
            $deliveryNote->shipping_method = $saleOrder->shipping_method;
            $deliveryNote->delivery_due_date = $saleOrder->delivery_date 
                ? Carbon::parse($saleOrder->delivery_date)->format('Y-m-d')
                : Carbon::now()->format('Y-m-d');
            $deliveryNote->customer_type = 'existing';
            $deliveryNote->customer_id = $saleOrder->customer_id;
            $deliveryNote->contact_person_id = $saleOrder->contact_person_id;
            $deliveryNote->salesman_id = $saleOrder->salesperson_id;
            $deliveryNote->terms_conditions = $saleOrder->terms_conditions;
            $deliveryNote->save();

            // Link delivery note to sale invoice
            $saleInvoice->deliveryNoteSaleInvoices()->create([
                'delivery_note_id' => $deliveryNote->id
            ]);

            // Initialize totals
            $invoiceAmount = 0;
            $totalWithoutTax = 0;
            $totalTaxAmount = 0;
            $totalCostOfGoodsSold = 0;

            // Create a mapping of sale order item IDs to order items for easy lookup
            $orderItemsMap = [];
            foreach ($saleOrder->items as $orderItem) {
                $orderItemsMap[$orderItem->id] = $orderItem;
            }

            // Process items from the request
            foreach ($request->items as $requestItem) {
                // Skip items with zero delivered quantity
                if ($requestItem['delivered_quantity'] <= 0) {
                    continue;
                }

                // Get the corresponding sale order item using sale_order_item_id
                $orderItemId = $requestItem['sale_order_item_id'];
                
                // Handle existing sale order items
                if ($orderItemId && isset($orderItemsMap[$orderItemId])) {
                    $orderItem = $orderItemsMap[$orderItemId];
                } 
                // Handle new items added during conversion (when sale_order_item_id is null)
                elseif (!$orderItemId) {
                    // Create a mock order item object from the request data for new items
                    $orderItem = (object) [
                        'product_assembly_id' => $requestItem['product_assembly_id'] ?? null,
                        'raw_product_id' => $requestItem['raw_product_id'] ?? null,
                        'description' => $requestItem['description'] ?? '',
                        'capacity' => $requestItem['capacity'] ?? 0,
                        'quantity' => $requestItem['quantity'] ?? 0,
                        'discount_amount' => $requestItem['discount_amount'] ?? 0,
                        'sale_price' => $requestItem['sale_price'] ?? 0,
                        'tax_category_id' => $requestItem['tax_category_id'] ?? null,
                        'tax_rate' => $requestItem['tax_rate'] ?? 0,
                    ];
                } else {
                    // Skip items that reference non-existent sale order items
                    continue;
                }

                // Initialize variables
                $salePrice = 0;
                $discountAmount = 0;
                $taxRate = 0;
                $quantity = 0;
                
                // Set values based on whether it's an existing order item or new item
                if ($orderItemId) {
                    // Existing sale order item
                    $salePrice = $orderItem->sale_price ?? 0;
                    $discountAmount = $orderItem->discount_amount ?? 0;
                    $taxRate = $orderItem->tax_rate ?? 0;
                    $quantity = $orderItem->quantity ?? $requestItem['delivered_quantity'];
                } else {
                    // New item added during conversion
                    $salePrice = floatval($requestItem['sale_price'] ?? 0);
                    $discountAmount = floatval($requestItem['discount_amount'] ?? 0);
                    $taxRate = floatval($requestItem['tax_rate'] ?? 0);
                    $quantity = floatval($requestItem['quantity'] ?? $requestItem['delivered_quantity']);
                }
                
                $baseAmount = ($salePrice * $requestItem['delivered_quantity']) - $discountAmount;
                $calculatedTaxAmount = $baseAmount * ($taxRate / 100);
                $calculatedGrandTotal = $baseAmount + $calculatedTaxAmount;
                
                // Use pre-calculated values for new items if available
                if (!$orderItemId && isset($requestItem['tax_amount'])) {
                    $calculatedTaxAmount = floatval($requestItem['tax_amount']);
                    $calculatedGrandTotal = floatval($requestItem['grand_total'] ?? ($baseAmount + $calculatedTaxAmount));
                }

                // Create sale invoice item
                $invoiceItem = $saleInvoice->saleInvoiceItems()->create([
                    'product_assembly_id' => $orderItem->product_assembly_id ?? null,
                    'raw_product_id' => $orderItem->raw_product_id ?? null,
                    'description' => $orderItem->description ?? '',
                    'capacity' => $orderItem->capacity ?? 0,
                    'quantity' => $quantity,
                    'delivered_quantity' => $requestItem['delivered_quantity'],
                    'discount_amount' => $discountAmount,
                    'sale_price' => $salePrice,
                    'tax_category_id' => $orderItem->tax_category_id ?? null,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $calculatedTaxAmount,
                    'grand_total' => $calculatedGrandTotal,
                ]);

                // Create delivery note item
                $deliveryNoteItem = $deliveryNote->deliveryNoteItems()->create([
                    'product_assembly_id' => $orderItem->product_assembly_id ?? null,
                    'raw_product_id' => $orderItem->raw_product_id ?? null,
                    'description' => $orderItem->description ?? '',
                    'capacity' => $orderItem->capacity ?? 0,
                    'quantity' => $quantity,
                    'delivered_quantity' => $requestItem['delivered_quantity'],
                    'sale_price' => $salePrice,
                    'tax_category_id' => $orderItem->tax_category_id ?? null,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $calculatedTaxAmount,
                    'grand_total' => $calculatedGrandTotal,
                ]);
                
                // Update stock based on product type
                if ($saleInvoice->invoice_for == 1 && ($orderItem->product_assembly_id ?? null) && ($orderItem->raw_product_id ?? null)) {
                    // Update finished goods stock
                    $finishGoodStocks = ProductStock::query()
                        ->where('stock_type', 'finish_goods')
                        ->where('raw_product_id', $orderItem->raw_product_id)
                        ->where('product_assembly_id', $orderItem->product_assembly_id)
                        ->first();

                    if ($finishGoodStocks) {
                        $remainingQuantity = $finishGoodStocks->quantity - $requestItem['delivered_quantity'];
                        $finishGoodStocks->update([
                            'quantity' => $remainingQuantity,
                            'stock_status' => $remainingQuantity > 0 ? 'in_stock' : 'out_of_stock',
                            'no_of_revision' => $finishGoodStocks->no_of_revision + 1,
                            'is_revised' => true
                        ]);
                    }
                } elseif ($saleInvoice->invoice_for == 2 && ($orderItem->raw_product_id ?? null)) {
                    // Update raw material stock
                    $rawProductStockDetail = ProductStock::query()
                        ->where('stock_type', 'raw_product')
                        ->where('raw_product_id', $orderItem->raw_product_id)
                        ->first();

                    if ($rawProductStockDetail) {
                        $remainingQuantity = $rawProductStockDetail->quantity - $requestItem['delivered_quantity'];
                        $rawProductStockDetail->update([
                            'quantity' => $remainingQuantity,
                            'stock_status' => $remainingQuantity > 0 ? 'in_stock' : 'out_of_stock',
                            'no_of_revision' => $rawProductStockDetail->no_of_revision + 1,
                            'is_revised' => true
                        ]);
                    }
                }

                // Calculate subtotal (without tax)
                $itemSubtotal = ($orderItem->sale_price * $requestItem['delivered_quantity']) - ($orderItem->discount_amount ?? 0);
                $itemTaxAmount = $itemSubtotal * (($orderItem->tax_rate ?? 0) / 100);
                $itemTotal = $itemSubtotal + $itemTaxAmount;
                
                // For new items, use the pre-calculated values from request if available
                if (!$orderItemId && isset($requestItem['sub_total'])) {
                    $itemSubtotal = floatval($requestItem['sub_total']);
                    $itemTaxAmount = floatval($requestItem['tax_amount'] ?? 0);
                    $itemTotal = floatval($requestItem['grand_total'] ?? ($itemSubtotal + $itemTaxAmount));
                }

                // Update totals
                $totalWithoutTax += $itemSubtotal;
                $totalTaxAmount += $itemTaxAmount;
                $invoiceAmount += $itemTotal;

                // Calculate cost of goods sold based on product type
                if ($saleInvoice->invoice_for == 1 && ($orderItem->product_assembly_id ?? null)) {
                    $productAssembly = ProductAssembly::find($orderItem->product_assembly_id);
                    if ($productAssembly) {
                        $formulaCost = $productAssembly->productAssemblyItems->sum('total');
                        $totalCostOfGoodsSold += $formulaCost * $requestItem['delivered_quantity'];
                    }
                } elseif ($saleInvoice->invoice_for == 2 && ($orderItem->raw_product_id ?? null)) {
                    $rawProduct = RawProduct::find($orderItem->raw_product_id);
                    if ($rawProduct) {
                        $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                        $totalCostOfGoodsSold += $valuationPrice * $requestItem['delivered_quantity'];
                    }
                } elseif ($saleInvoice->invoice_for == 3) {
                    // For miscellaneous items
                    $totalCostOfGoodsSold += $itemSubtotal;
                }
            }

            // Apply overall discount if enabled (from sale order)
            if ($saleInvoice->is_overall_discount == 1 && $saleInvoice->discount_amount > 0) {
                $invoiceAmount -= $saleInvoice->discount_amount;
            }

            // Update invoice total amount
            $saleInvoice->update([
                'total_amount' => $invoiceAmount,
            ]);

            // Update the sale order with the sale invoice ID and set status to "Invoice Created"
            $this->updateSaleOrderWithInvoice($request->sale_order_id, $saleInvoice->id, 'Invoice Created');

            // Handle accounting transactions
            // Get account configurations
            $unBilledReceivableAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'un_billed_receivable_account_id')
                ->firstOrFail();
                
            $unEarnedIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'un_earned_income_account_id')
                ->firstOrFail();
                
            $accountReceivable = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->firstOrFail();
                
            $vatOutputAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'vat_output_account_id')
                ->firstOrFail();
                
            $salesIncomeAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'sale_income_account_id')
                ->firstOrFail();
                
            $costOfGoodDeliveredAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_delivered_account_id')
                ->firstOrFail();
                
            $costOfGoodSoldAccount = AccountingConfiguration::where('accounting_category', 'sales')
                ->where('name', 'cost_of_good_sold_raw_material_account_id')
                ->firstOrFail();

            // Create accounting transactions
            // Cost of goods sold transactions
            $this->doAccountTransaction(
                $costOfGoodDeliveredAccount->account_id,
                $costOfGoodDeliveredAccount->decrease,
                'Cost of goods sold (Delivered) account credited',
                $totalCostOfGoodsSold,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            $this->doAccountTransaction(
                $costOfGoodSoldAccount->account_id,
                $costOfGoodSoldAccount->increase,
                'Cost of goods sold (Raw Material) account debited',
                $totalCostOfGoodsSold,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            // Un-billed and un-earned account transactions
            $this->doAccountTransaction(
                $unBilledReceivableAccount->account_id,
                $unBilledReceivableAccount->decrease,
                'Un-billed receivable amount credited',
                $totalWithoutTax,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            // Create the corresponding debit entry for delivery note
            $this->doAccountTransaction(
                $unBilledReceivableAccount->account_id,
                $unBilledReceivableAccount->increase,
                'Un-billed receivable amount debited',
                $totalWithoutTax,
                'delivery_note',
                DeliveryNote::class,
                $deliveryNote->id
            );

            $this->doAccountTransaction(
                $unEarnedIncomeAccount->account_id,
                $unEarnedIncomeAccount->increase,
                'Un earned income account debited',
                $totalWithoutTax,
                'delivery_note',
                DeliveryNote::class,
                $deliveryNote->id
            );

            $this->doAccountTransaction(
                 $unEarnedIncomeAccount->account_id,
                 $unEarnedIncomeAccount->decrease,
                 'Un earned income account credited',
                 $totalWithoutTax,
                 'sale_invoice',
                 SaleInvoice::class,
                 $saleInvoice->id
             );

            // Sales income transaction
            $this->doAccountTransaction(
                $salesIncomeAccount->account_id,
                $salesIncomeAccount->increase,
                'Income from sale account credited',
                $totalWithoutTax,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            // Accounts receivable transaction
            $this->doAccountTransaction(
                $accountReceivable->account_id,
                $accountReceivable->increase,
                'Sale invoice receivable amount debited',
                $invoiceAmount,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            // VAT output transaction
            $this->doAccountTransaction(
                $vatOutputAccount->account_id,
                $vatOutputAccount->increase,
                'Sale invoice payable vat credited',
                $totalTaxAmount,
                'sale_invoice',
                SaleInvoice::class,
                $saleInvoice->id
            );

            // Load relationships for response
            return SaleInvoice::with([
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCountry',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryState',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryCity',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'customer', 
                'contactPerson', 
                'salesman',
                'saleOrder',
                'quotation',
                'saleInvoiceItems.productAssembly',
                'saleInvoiceItems.rawProduct',
                'saleInvoiceItems.taxCategory'
            ])->findOrFail($saleInvoice->id);
        }, 'Sale invoice created successfully', 'Failed to create sale invoice');
    }
    
    /**
     * Update the sale_invoice_id in the sale order after converting to invoice
     * This ensures the bidirectional relationship is maintained
     */
    private function updateSaleOrderWithInvoice($saleOrderId, $saleInvoiceId, $status = 'Invoice Created')
    {
        if ($saleOrderId && $saleInvoiceId) {
            SaleOrder::where('id', $saleOrderId)->update([
                'sale_invoice_id' => $saleInvoiceId,
                'status' => $status
            ]);
            
            // Add status tracking entry
            \App\Models\Admin\StatusTracking::create([
                'source_id' => $saleOrderId,
                'source_type' => \App\Models\Sale\SaleOrder::class,
                'tracking_through' => 'sale_order',
                'status' => $status,
                'remarks' => 'Sale Order converted to Invoice',
            ]);
        }
    }

    /**
     * Get sale invoices for credit notes by customer name (for walk-in customers)
     */
    public function getSaleInvoicesForCreditNoteByCustomerName(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Get the invoice_for parameter (1=Finished Goods, 2=Raw Materials, 3=Miscellaneous)
            $invoiceFor = $request->query('invoice_for', null);
            $customerName = $request->query('customer_name');
            
            if (empty($customerName)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer name is required'
                ], 400);
            }
            
            $saleInvoices = SaleInvoice::with([
                'customer',
                'contactPerson',
                'salesman',
                'customerPayments',
                'deliveryNoteSaleInvoices.deliveryNote.deliveryNoteItems',
                'creditNoteSaleInvoice.creditNote.creditNoteItems',
                'saleInvoiceItems.productAssembly',
                'saleInvoiceItems.rawProduct',
                'saleInvoiceItems.taxCategory',
                'saleOrder',
                'quotation'
            ])
                ->when($invoiceFor !== null, function($query) use ($invoiceFor) {
                    return $query->where('invoice_for', $invoiceFor);
                })
                ->where(function($query) use ($customerName) {
                    $query->whereHas('customer', function($q) use ($customerName) {
                        $q->where('name', 'like', '%' . $customerName . '%');
                    })
                    ->orWhere('customer_name', 'like', '%' . $customerName . '%');
                })
                ->latest()
                ->get();

            $invoicesWithRemainingQuantity = $saleInvoices->map(function ($saleInvoice) {
                // Process both sale invoice items and delivery note items
                $saleInvoice->saleInvoiceItems->each(function ($saleInvoiceItem) use ($saleInvoice) {
                    $totalDeliveredQuantity = $saleInvoiceItem->delivered_quantity;
                    $totalReturnedQuantity = 0;

                    // Calculate total returned quantity from all credit notes for this item
                    if ($saleInvoice->creditNoteSaleInvoice) {
                        foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                            if ($creditNoteLink->creditNote) {
                                // For product items (both Finished Goods and Raw Materials)
                                if ($saleInvoiceItem->product_assembly_id || $saleInvoiceItem->raw_product_id) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        // Match by product assembly ID for Finished Goods
                                        if ($saleInvoiceItem->product_assembly_id && 
                                            $creditNoteItem->product_assembly_id === $saleInvoiceItem->product_assembly_id) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                        // Match by raw product ID for both Finished Goods and Raw Materials
                                        elseif ($saleInvoiceItem->raw_product_id && 
                                                $creditNoteItem->raw_product_id === $saleInvoiceItem->raw_product_id) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                                // For miscellaneous items, match by description
                                elseif ($saleInvoiceItem->description) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        if ($creditNoteItem->description === $saleInvoiceItem->description) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // Calculate remaining quantity
                    $remainingQuantity = $totalDeliveredQuantity - $totalReturnedQuantity;
                    $saleInvoiceItem->remaining_quantity = max(0, $remainingQuantity);
                });

                // Also do the same for delivery note items
                foreach ($saleInvoice->deliveryNoteSaleInvoices as $deliveryNoteSaleInvoice) {
                    foreach ($deliveryNoteSaleInvoice->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                        $totalDeliveredQuantity = $deliveryNoteItem->delivered_quantity;
                        $totalReturnedQuantity = 0;

                        if ($saleInvoice->creditNoteSaleInvoice) {
                            foreach ($saleInvoice->creditNoteSaleInvoice as $creditNoteLink) {
                                if ($creditNoteLink->creditNote) {
                                    foreach ($creditNoteLink->creditNote->creditNoteItems as $creditNoteItem) {
                                        // Match by product_assembly_id or raw_product_id
                                        if (
                                            ($deliveryNoteItem->product_assembly_id && 
                                             $creditNoteItem->product_assembly_id === $deliveryNoteItem->product_assembly_id) ||
                                            ($deliveryNoteItem->raw_product_id && 
                                             $creditNoteItem->raw_product_id === $deliveryNoteItem->raw_product_id) ||
                                            ($deliveryNoteItem->description && 
                                             $creditNoteItem->description === $deliveryNoteItem->description)
                                        ) {
                                            $totalReturnedQuantity += $creditNoteItem->returned_quantity;
                                        }
                                    }
                                }
                            }
                        }

                        $remainingQuantity = $totalDeliveredQuantity - $totalReturnedQuantity;
                        if ($remainingQuantity > 0) {
                            $deliveryNoteItem->remaining_quantity = $remainingQuantity;
                        }
                    }
                }

                return $saleInvoice;
            })->filter(function ($saleInvoice) {
                // Only include invoices that have at least one item with remaining quantity
                $hasRemainingItems = false;
                
                // Check sale invoice items
                foreach ($saleInvoice->saleInvoiceItems as $item) {
                    if (isset($item->remaining_quantity) && $item->remaining_quantity > 0) {
                        $hasRemainingItems = true;
                        break;
                    }
                }
                
                // If we didn't find any remaining items in sale invoice items, check delivery note items
                if (!$hasRemainingItems) {
                    foreach ($saleInvoice->deliveryNoteSaleInvoices as $deliveryNoteSaleInvoice) {
                        foreach ($deliveryNoteSaleInvoice->deliveryNote->deliveryNoteItems as $deliveryNoteItem) {
                            if (isset($deliveryNoteItem->remaining_quantity) && $deliveryNoteItem->remaining_quantity > 0) {
                                $hasRemainingItems = true;
                                break 2;
                            }
                        }
                    }
                }
                
                return $hasRemainingItems;
            });
            
            return $invoicesWithRemainingQuantity->values()->toArray();
        }, 'Sale invoices retrieved successfully', 'Failed to retrieve sale invoices');
    }

    /**
     * Validate delivery note-based invoice requirements
     */
    private function validateDeliveryNoteBasedInvoice($request, $selectedDeliveryNotes)
    {
        // Validate delivery note ownership
        $customerId = $request->customer_type === 'existing' ? $request->customer_id : null;
        $contactPersonId = $request->customer_type === 'existing' ? $request->contact_person_id : null;

        if ($customerId) {
            $invalidDeliveryNotes = DeliveryNote::whereIn('id', $selectedDeliveryNotes)
                ->where(function($query) use ($customerId, $contactPersonId) {
                    $query->where('customer_id', '!=', $customerId);
                    if ($contactPersonId) {
                        $query->orWhere('contact_person_id', '!=', $contactPersonId);
                    }
                })
                ->exists();

            if ($invalidDeliveryNotes) {
                throw new \Exception('Selected delivery notes must belong to the same customer and contact person.');
            }
        }

        // Validate delivery note status and check for existing invoices
        foreach ($selectedDeliveryNotes as $deliveryNoteId) {
            $deliveryNote = DeliveryNote::with('deliveryNoteItems')->find($deliveryNoteId);
            
            if (!$deliveryNote) {
                throw new \Exception("Delivery note with ID {$deliveryNoteId} not found.");
            }

            // Check if delivery note already has associated sale invoices
            $existingInvoices = \App\Models\Sale\DeliveryNoteSaleInvoice::where('delivery_note_id', $deliveryNoteId)->count();
            
            if ($existingInvoices > 0) {
                throw new \Exception("Delivery note {$deliveryNote->delivery_note_code} is already associated with an invoice.");
            }
        }

        // Validate item quantities
        $deliveryNoteItemsMap = [];
        foreach ($selectedDeliveryNotes as $deliveryNoteId) {
            $deliveryNote = DeliveryNote::with('deliveryNoteItems')->find($deliveryNoteId);
            foreach ($deliveryNote->deliveryNoteItems as $item) {
                $key = $item->product_assembly_id . '_' . $item->raw_product_id . '_' . $item->description;
                $deliveryNoteItemsMap[$key] = [
                    'delivery_note_id' => $deliveryNoteId,
                    'item_id' => $item->id,
                    'available_quantity' => $item->delivered_quantity,
                    'product_assembly_id' => $item->product_assembly_id,
                    'raw_product_id' => $item->raw_product_id,
                    'description' => $item->description,
                ];
            }
        }

        // Validate request items against delivery note items
        $items = $request->items; // Create a copy to modify
        
        foreach ($items as $index => $requestItem) {
            // Skip items that are clearly from sale orders (they have sale_order_item_id)
            if (isset($requestItem['sale_order_item_id']) && $requestItem['sale_order_item_id']) {
                continue;
            }

            // Only validate items that should come from delivery notes
            if (!isset($requestItem['from_delivery_note']) || !$requestItem['from_delivery_note']) {
                continue;
            }

            $itemKey = ($requestItem['product_assembly_id'] ?? null) . '_' . 
                      ($requestItem['raw_product_id'] ?? null) . '_' . 
                      ($requestItem['description'] ?? null);

            if (!isset($deliveryNoteItemsMap[$itemKey])) {
                throw new \Exception('Invoice item does not match any item in the selected delivery notes.');
            }

            $deliveryNoteItem = $deliveryNoteItemsMap[$itemKey];
            $requestedQty = $requestItem['delivered_quantity'] ?? $requestItem['quantity'] ?? 0;
            
            if ($requestedQty > $deliveryNoteItem['available_quantity']) {
                throw new \Exception("Requested quantity ({$requestedQty}) exceeds available quantity ({$deliveryNoteItem['available_quantity']}) for delivery note item.");
            }

            // Update the item copy with delivery_note_id
            $items[$index]['delivery_note_id'] = $deliveryNoteItem['delivery_note_id'];
        }
        
        // Merge the updated items back to the request
        $request->merge(['items' => $items]);
    }

    /**
     * STEP 14: Get available stock for sales (formula-wise, not batch-wise)
     * 
     * Returns stock aggregated by formula for sales item modal.
     * User selects formula and quantity, backend handles batch allocation.
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAvailableStock()
    {
        return $this->doDBTransaction(function () {
            $finishedGoodsService = app(\App\Services\FinishedGoodsService::class);
            
            return $finishedGoodsService->getAllFormulasWithStock();
        }, 'Available stock retrieved successfully', 'Failed to retrieve available stock');
    }

    /**
     * Get stock summary for a specific formula.
     * 
     * @param int $formulaId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFormulaStock($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $finishedGoodsService = app(\App\Services\FinishedGoodsService::class);
            
            return $finishedGoodsService->getFormulaStockSummary((int) $formulaId);
        }, 'Formula stock retrieved successfully', 'Failed to retrieve formula stock');
    }

    /**
     * STEP 16: Create formula-based sale invoice item
     * 
     * Stores formula-based sales with automatic FIFO batch allocation.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function createFormulaBasedSaleItem(Request $request)
    {
        $request->validate([
            'sale_invoice_id' => 'required|exists:sale_invoices,id',
            'formula_id' => 'required|exists:formulations,id',
            'quantity' => 'required|numeric|min:1',
            'unit_price' => 'required|numeric|min:0',
            'tax_category_id' => 'required|exists:tax_categories,id',
            'tax_rate' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string|max:500',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $finishedGoodsService = app(\App\Services\FinishedGoodsService::class);
            $salesService = app(\App\Services\SalesService::class);

            // Step 16.1: Validate Stock
            $stockCheck = $finishedGoodsService->checkStockAvailability(
                $request->formula_id,
                $request->quantity
            );

            if (!$stockCheck['available']) {
                return response()->json([
                    'success' => false,
                    'message' => $stockCheck['message'],
                    'available_quantity' => $stockCheck['available_quantity'],
                    'requested_quantity' => $stockCheck['requested_quantity'],
                ], 422);
            }

            // Get formula details
            $formula = \App\Models\Manufacturing\Formulation::find($request->formula_id);
            $formulaSummary = $finishedGoodsService->getFormulaStockSummary($request->formula_id);

            // Calculate totals
            $quantity = $request->quantity;
            $unitPrice = $request->unit_price;
            $discountAmount = $request->discount_amount ?? 0;
            $taxRate = $request->tax_rate ?? 0;
            
            $subTotal = ($quantity * $unitPrice) - $discountAmount;
            $taxAmount = $subTotal * ($taxRate / 100);
            $grandTotal = $subTotal + $taxAmount;

            // Step 16.3: Create Sale Invoice Item
            $saleInvoiceItem = \App\Models\Sale\SaleInvoiceItem::create([
                'sale_invoice_id' => $request->sale_invoice_id,
                'formulation_id' => $request->formula_id,
                'product_assembly_id' => null, // Formula-based, not product assembly
                'raw_product_id' => null,
                'description' => $request->description ?? $formula->formula_name,
                'capacity' => $formulaSummary['capacity_per_drum'] ?? 0,
                'capacity_per_unit' => $formulaSummary['capacity_label'] ?? null,
                'capacity_value' => $formulaSummary['capacity_per_drum'] ?? null,
                'capacity_unit' => $formulaSummary['capacity_unit'] ?? 'kg',
                'quantity' => $quantity,
                'delivered_quantity' => $quantity,
                'sale_price' => $unitPrice,
                'discount_amount' => $discountAmount,
                'tax_category_id' => $request->tax_category_id,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'grand_total' => $grandTotal,
            ]);

            // Step 16.2 & 16.4: Allocate Batches and Create Allocation Records
            $allocationResult = $salesService->allocateBatchesForSale(
                $request->formula_id,
                $quantity,
                $saleInvoiceItem->id
            );

            if (!$allocationResult['success']) {
                // Rollback the sale invoice item creation
                $saleInvoiceItem->delete();
                
                return response()->json([
                    'success' => false,
                    'message' => $allocationResult['message'],
                ], 422);
            }

            // Step 16.5: Update Stock
            $salesService->updateStockAfterSale($allocationResult['allocations']);

            // Update the sale invoice item with the first production_id for reference
            if (!empty($allocationResult['allocations'])) {
                $saleInvoiceItem->update([
                    'production_id' => $allocationResult['allocations'][0]['production_id'],
                ]);
            }

            Log::info("Formula-based sale item created", [
                'sale_invoice_item_id' => $saleInvoiceItem->id,
                'formula_id' => $request->formula_id,
                'quantity' => $quantity,
                'allocations' => count($allocationResult['allocations']),
                'total_cost' => $allocationResult['total_cost'],
            ]);

            return [
                'success' => true,
                'message' => 'Sale item created successfully',
                'sale_invoice_item' => $saleInvoiceItem->load(['formulation', 'batchAllocations']),
                'allocation_summary' => [
                    'total_allocated' => $allocationResult['total_allocated'],
                    'batches_used' => count($allocationResult['allocations']),
                    'total_cost' => $allocationResult['total_cost'],
                ],
            ];
        }, 'Formula-based sale item created successfully', 'Failed to create formula-based sale item');
    }

    /**
     * Check stock availability for a formula before sale.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkFormulaStockAvailability(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'quantity' => 'required|numeric|min:1',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $finishedGoodsService = app(\App\Services\FinishedGoodsService::class);
            
            return $finishedGoodsService->checkStockAvailability(
                $request->formula_id,
                $request->quantity
            );
        }, 'Stock availability checked successfully', 'Failed to check stock availability');
    }
}
