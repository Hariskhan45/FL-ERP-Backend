<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\TaxCategory;
use App\Models\General\ContactPerson;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerType;
use App\Models\Sale\Quotation;
use App\Models\Warehouse\ProductStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class QuotationController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $query = Quotation::query()
                ->with(['salesman', 'customer', 'contactPerson', 'createdBy', 'updatedBy', 'deliveryNote', 'saleOrder']);

            // Filter by status if provided
            if ($request->has('status')) {
                $query->where('status', $request->status);
            } 

            return $query->get();
        }, 'Quotation retrieved successfully', 'Failed to retrieve quotation');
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
        $request->validate([
            'quotation_for' => 'required|in:1,2,3',
            'receipt_delivery_due_days' => 'required|integer|min:1',
            'delivery_due_in_days' => 'required|integer|min:1',
            'delivery_due_date' => 'required|date',
            'salesman_id' => 'required|exists:users,id',
            'customer_type' => 'required|in:existing,walk-in',
            'customer_id' => 'required_if:customer_type,existing|nullable|exists:customers,id',
            'contact_person_id' => 'required_if:customer_type,existing|nullable|exists:contact_persons,id',
            'customer_name' => 'required_if:customer_type,walk-in',
            'customer_email' => 'nullable|email',
            'customer_phone' => 'required_if:customer_type,walk-in',
            'customer_trn' => 'nullable',
            'customer_address' => 'nullable',
            'discount_amount' => 'nullable|numeric|min:0',
            'quotation_date' => 'nullable|date',
            'po_number' => 'nullable|string|max:255',
            'internal_document_no' => 'nullable|string|max:255',
            'is_overall_discount' => 'nullable|boolean',
            'is_same_as_customer' => 'nullable|boolean',
            'received_by' => 'nullable|string|max:255',
            'delivery_country_id' => 'nullable|exists:countries,id',
            'delivery_state_id' => 'nullable|exists:states,id',
            'delivery_city_id' => 'nullable|exists:cities,id',
            'delivery_address' => 'nullable|string|max:255',
            'delivery_zip_code' => 'nullable|string|max:255',
            'shipping_terms' => 'nullable|string|max:255',
            'shipping_method' => 'nullable|string|max:255',
            'delivery_date' => 'nullable|date',
            'is_proforma_invoice' => 'nullable|boolean',
            'terms_conditions' => 'nullable|string',
            'quotation_items' => 'required|array|min:1',
            'quotation_items.*.raw_product_id' => 'nullable|exists:raw_products,id',
            'quotation_items.*.product_assembly_id' => 'nullable',
            'quotation_items.*.description' => 'nullable|string',
            'quotation_items.*.capacity' => 'nullable|numeric|min:0',
            'quotation_items.*.quantity' => 'required|numeric|min:0.01',
            'quotation_items.*.sale_price' => 'required|numeric|min:0',
            'quotation_items.*.sub_total' => 'nullable|numeric|min:0',
            'quotation_items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'quotation_items.*.tax_amount' => 'nullable|numeric|min:0',
            'quotation_items.*.grand_total' => 'nullable|numeric|min:0',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $quotation = new Quotation();
            $quotation->quotation_code = generateCode('quotation')['quotation'];
            $quotation->quotation_for = $request->quotation_for;
            $quotation->receipt_delivery_due_days = $request->receipt_delivery_due_days;
            $quotation->delivery_due_in_days = $request->delivery_due_in_days;
            $quotation->delivery_due_date = Carbon::parse($request->delivery_due_date)->format('Y-m-d');
            $quotation->salesman_id = $request->salesman_id;
            $quotation->is_proforma_invoice = $request->is_proforma_invoice ? 1 : 0;
            $quotation->discount_amount = $request->discount_amount;
            $quotation->terms_conditions = $request->terms_conditions;
            
            // Handle customer based on customer_type
            if ($request->customer_type === 'existing') {
                $quotation->customer_id = $request->customer_id;
                $quotation->contact_person_id = $request->contact_person_id;
            } else {
                // Handle walk-in customer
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
                    $quotation->customer_id = $existingCustomer->id;
                    // Find existing contact person for this customer
                    $contactPerson = ContactPerson::where('relation_id', $existingCustomer->id)
                        ->where('relation_type', 2) // 2 = customer
                        ->first();
                    if ($contactPerson) {
                        $quotation->contact_person_id = $contactPerson->id;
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
                    
                    // Create a contact person for the walk-in customer
                    $contactPerson = ContactPerson::create([
                        'relation_id' => $customer->id,
                        'relation_type' => 2, // 2 = customer
                        'is_active' => 1,
                        'name' => $request->customer_name,
                        'phone' => $request->customer_phone,
                        'email' => $request->customer_email ?? '',
                    ]);
                    
                    $quotation->customer_id = $customer->id;
                    $quotation->contact_person_id = $contactPerson->id;
                }
                
                // Store walk-in customer data in quotation if columns exist
                if (Schema::hasColumn('quotations', 'customer_name')) {
                    $quotation->customer_name = $request->customer_name;
                }
                if (Schema::hasColumn('quotations', 'customer_email')) {
                    $quotation->customer_email = $request->customer_email;
                }
                if (Schema::hasColumn('quotations', 'customer_phone')) {
                    $quotation->customer_phone = $request->customer_phone;
                }
                if (Schema::hasColumn('quotations', 'customer_trn')) {
                    $quotation->customer_trn = $request->customer_trn;
                }
                if (Schema::hasColumn('quotations', 'customer_address')) {
                    $quotation->customer_address = $request->customer_address;
                }
            }
            
            // New fields from the payload - check if columns exist before setting
            if ($request->has('quotation_date') && Schema::hasColumn('quotations', 'quotation_date')) {
                $quotation->quotation_date = Carbon::parse($request->quotation_date)->format('Y-m-d');
            }
            if ($request->has('po_number') && Schema::hasColumn('quotations', 'po_number')) {
                $quotation->po_number = $request->po_number;
            }
            if ($request->has('internal_document_no') && Schema::hasColumn('quotations', 'internal_document_no')) {
                $quotation->internal_document_no = $request->internal_document_no;
            }
            if ($request->has('is_overall_discount') && Schema::hasColumn('quotations', 'is_overall_discount')) {
                $quotation->is_overall_discount = $request->is_overall_discount ? 1 : 0;
            }
            if ($request->has('customer_type') && Schema::hasColumn('quotations', 'customer_type')) {
                $quotation->customer_type = $request->customer_type;
            }
            if ($request->has('is_same_as_customer') && Schema::hasColumn('quotations', 'is_same_as_customer')) {
                $quotation->is_same_as_customer = $request->is_same_as_customer ? 1 : 0;
            }
            if ($request->has('received_by') && Schema::hasColumn('quotations', 'received_by')) {
                $quotation->received_by = $request->received_by;
            }
            if ($request->has('delivery_country_id') && Schema::hasColumn('quotations', 'delivery_country_id')) {
                $quotation->delivery_country_id = $request->delivery_country_id;
            }
            if ($request->has('delivery_state_id') && Schema::hasColumn('quotations', 'delivery_state_id')) {
                $quotation->delivery_state_id = $request->delivery_state_id;
            }
            if ($request->has('delivery_city_id') && Schema::hasColumn('quotations', 'delivery_city_id')) {
                $quotation->delivery_city_id = $request->delivery_city_id;
            }
            if ($request->has('delivery_address') && Schema::hasColumn('quotations', 'delivery_address')) {
                $quotation->delivery_address = $request->delivery_address;
            }
            if ($request->has('delivery_zip_code') && Schema::hasColumn('quotations', 'delivery_zip_code')) {
                $quotation->delivery_zip_code = $request->delivery_zip_code;
            }
            if ($request->has('shipping_terms') && Schema::hasColumn('quotations', 'shipping_terms')) {
                $quotation->shipping_terms = $request->shipping_terms;
            }
            if ($request->has('shipping_method') && Schema::hasColumn('quotations', 'shipping_method')) {
                $quotation->shipping_method = $request->shipping_method;
            }
            if ($request->has('delivery_date') && $request->delivery_date && Schema::hasColumn('quotations', 'delivery_date')) {
                $quotation->delivery_date = Carbon::parse($request->delivery_date)->format('Y-m-d');
            }
            
            // If coming from sale order, set the relationship - but check if column exists first
            if ($request->has('sale_order_id') && Schema::hasColumn('quotations', 'sale_order_id')) {
                $quotation->sale_order_id = $request->sale_order_id;
            }
            $quotation->save();

            $items = collect($request->quotation_items);

            if ($items->isEmpty()) {
                throw new \Exception('Quotation items are required');
            }

            $data = [];
            
            // Calculate total items subtotal for overall discount calculation
            $totalItemsSubtotal = 0;
            foreach ($items as $item) {
                $totalItemsSubtotal += ($item['quantity'] * $item['sale_price']);
            }
            
            if ($quotation->quotation_for == 1) {
                foreach ($items as $item) {
                    // Validate IDs - convert 0 to null
                    $sentProductAssemblyId = $item['product_assembly_id'] > 0 ? $item['product_assembly_id'] : null;
                    $rawProductId = $item['raw_product_id'] > 0 ? $item['raw_product_id'] : null;
                    
                    $productAssemblyId = null;
                    $formulationId = null;

                    if ($sentProductAssemblyId) {
                        if (ProductAssembly::where('id', $sentProductAssemblyId)->exists()) {
                            $productAssemblyId = $sentProductAssemblyId;
                        } elseif (Formulation::where('id', $sentProductAssemblyId)->exists()) {
                            $formulationId = $sentProductAssemblyId;
                        } else {
                            throw new \Exception("Invalid Product Assembly or Formulation ID: {$sentProductAssemblyId}");
                        }
                    }
                    
                    // Check if at least one ID is valid
                    if (!$productAssemblyId && !$formulationId && !$rawProductId) {
                        throw new \Exception('Either product assembly, formulation, or raw product ID is required for each item');
                    }
                    
                    $taxCategory = TaxCategory::query()->where('name', 'VAT')->first();
                    if (!$taxCategory) {
                        throw new \Exception('VAT tax category not found');
                    }

                    // Calculate discount and tax correctly
                    $baseSubtotal = $item['quantity'] * $item['sale_price'];
                    
                    // Calculate item discount based on type and value
                    $itemDiscountAmount = 0;
                    if (isset($item['discount_type']) && isset($item['discount_value']) && $item['discount_value'] > 0) {
                        if ($item['discount_type'] === 'percentage') {
                            $itemDiscountAmount = ($baseSubtotal * $item['discount_value']) / 100;
                        } elseif ($item['discount_type'] === 'fixed') {
                            $itemDiscountAmount = $item['discount_value'];
                        }
                    } else {
                        // Fallback to discount_amount if provided
                        $itemDiscountAmount = $item['discount_amount'] ?? 0;
                    }
                    
                    // Apply overall discount proportionally if enabled
                    $overallDiscountAmount = 0;
                    if ($request->is_overall_discount && $request->discount_amount && $totalItemsSubtotal > 0) {
                        $overallDiscountAmount = ($baseSubtotal / $totalItemsSubtotal) * $request->discount_amount;
                    }
                    
                    $totalDiscountAmount = $itemDiscountAmount + $overallDiscountAmount;
                    $discountedSubtotal = $baseSubtotal - $totalDiscountAmount;
                    
                    // Calculate tax on discounted amount
                    $taxRate = $item['tax_rate'] ?? $taxCategory->rate;
                    $taxAmount = ($discountedSubtotal * $taxRate) / 100;
                    $grandTotal = $discountedSubtotal + $taxAmount;

                    $itemData = [
                        'product_assembly_id' => $productAssemblyId,
                        'formulation_id' => $formulationId,
                        'raw_product_id' => $rawProductId,
                        'capacity' => $item['capacity'],
                        'quantity' => $item['quantity'],
                        'sale_price' => $item['sale_price'],
                        'tax_category_id' => $taxCategory->id,
                        'tax_rate' => $taxRate,
                        'tax_amount' => round($taxAmount, 2),
                        'grand_total' => round($grandTotal, 2),
                    ];

                    // Add sub_total if column exists
                    if (Schema::hasColumn('quotation_items', 'sub_total')) {
                        $itemData['sub_total'] = $item['sub_total'] ?? $baseSubtotal;
                    }

                    // Add description if column exists
                    if (Schema::hasColumn('quotation_items', 'description')) {
                        $itemData['description'] = $item['description'] ?? null;
                    }

                    // Add discount_amount if column exists
                    if (Schema::hasColumn('quotation_items', 'discount_amount')) {
                        $itemData['discount_amount'] = round($totalDiscountAmount, 2);
                    }

                    // Add discount_type and discount_value if columns exist
                    if (Schema::hasColumn('quotation_items', 'discount_type')) {
                        $itemData['discount_type'] = $item['discount_type'] ?? null;
                    }
                    if (Schema::hasColumn('quotation_items', 'discount_value')) {
                        $itemData['discount_value'] = $item['discount_value'] ?? null;
                    }

                    $quotation->quotationItems()->create($itemData);
                }
            } elseif ($quotation->quotation_for == 2) {
                foreach ($items as $item) {
                    // Validate raw product ID - convert 0 to null
                    $rawProductId = $item['raw_product_id'] > 0 ? $item['raw_product_id'] : null;
                    
                    // Check if raw product ID is valid
                    if (!$rawProductId) {
                        throw new \Exception('Raw product ID is required for each item');
                    }
                    
                    $taxCategory = TaxCategory::query()->where('name', 'VAT')->first();
                    if (!$taxCategory) {
                        throw new \Exception('VAT tax category not found');
                    }
                    
                    // Calculate discount and tax correctly
                    $baseSubtotal = $item['quantity'] * $item['sale_price'];
                    
                    // Calculate item discount based on type and value
                    $itemDiscountAmount = 0;
                    if (isset($item['discount_type']) && isset($item['discount_value']) && $item['discount_value'] > 0) {
                        if ($item['discount_type'] === 'percentage') {
                            $itemDiscountAmount = ($baseSubtotal * $item['discount_value']) / 100;
                        } elseif ($item['discount_type'] === 'fixed') {
                            $itemDiscountAmount = $item['discount_value'];
                        }
                    } else {
                        // Fallback to discount_amount if provided
                        $itemDiscountAmount = $item['discount_amount'] ?? 0;
                    }
                    
                    // Apply overall discount proportionally if enabled
                    $overallDiscountAmount = 0;
                    if ($request->is_overall_discount && $request->discount_amount && $totalItemsSubtotal > 0) {
                        $overallDiscountAmount = ($baseSubtotal / $totalItemsSubtotal) * $request->discount_amount;
                    }
                    
                    $totalDiscountAmount = $itemDiscountAmount + $overallDiscountAmount;
                    $discountedSubtotal = $baseSubtotal - $totalDiscountAmount;
                    
                    // Calculate tax on discounted amount
                    $taxRate = $item['tax_rate'] ?? $taxCategory->rate;
                    $taxAmount = ($discountedSubtotal * $taxRate) / 100;
                    $grandTotal = $discountedSubtotal + $taxAmount;
                    
                    $itemData = [
                        'raw_product_id' => $rawProductId,
                        'quantity' => $item['quantity'],
                        'sale_price' => $item['sale_price'],
                        'tax_category_id' => $taxCategory->id,
                        'tax_rate' => $taxRate,
                        'tax_amount' => round($taxAmount, 2),
                        'grand_total' => round($grandTotal, 2),
                    ];

                    // Add sub_total if column exists
                    if (Schema::hasColumn('quotation_items', 'sub_total')) {
                        $itemData['sub_total'] = $item['sub_total'] ?? $baseSubtotal;
                    }

                    // Add description if column exists
                    if (Schema::hasColumn('quotation_items', 'description')) {
                        $itemData['description'] = $item['description'] ?? null;
                    }

                    // Add discount_amount if column exists
                    if (Schema::hasColumn('quotation_items', 'discount_amount')) {
                        $itemData['discount_amount'] = round($totalDiscountAmount, 2);
                    }

                    // Add discount_type and discount_value if columns exist
                    if (Schema::hasColumn('quotation_items', 'discount_type')) {
                        $itemData['discount_type'] = $item['discount_type'] ?? null;
                    }
                    if (Schema::hasColumn('quotation_items', 'discount_value')) {
                        $itemData['discount_value'] = $item['discount_value'] ?? null;
                    }

                    $quotation->quotationItems()->create($itemData);
                }
            } elseif ($quotation->quotation_for == 3) {
                foreach ($items as $item) {
                    // For type 3, we allow items without specific product references (like services or custom items)
                    $productAssemblyId = $item['product_assembly_id'] > 0 ? $item['product_assembly_id'] : null;
                    $rawProductId = $item['raw_product_id'] > 0 ? $item['raw_product_id'] : null;
                    
                    $taxCategory = TaxCategory::query()->where('name', 'VAT')->first();
                    if (!$taxCategory) {
                        throw new \Exception('VAT tax category not found');
                    }

                    // Calculate discount and tax correctly for type 3
                    $baseSubtotal = $item['quantity'] * $item['sale_price'];
                    
                    // Calculate item discount based on type and value
                    $itemDiscountAmount = 0;
                    if (isset($item['discount_type']) && isset($item['discount_value']) && $item['discount_value'] > 0) {
                        if ($item['discount_type'] === 'percentage') {
                            $itemDiscountAmount = ($baseSubtotal * $item['discount_value']) / 100;
                        } elseif ($item['discount_type'] === 'fixed') {
                            $itemDiscountAmount = $item['discount_value'];
                        }
                    } else {
                        // Fallback to discount_amount if provided
                        $itemDiscountAmount = $item['discount_amount'] ?? 0;
                    }
                    
                    // Apply overall discount proportionally if enabled
                    $overallDiscountAmount = 0;
                    if ($request->is_overall_discount && $request->discount_amount && $totalItemsSubtotal > 0) {
                        $overallDiscountAmount = ($baseSubtotal / $totalItemsSubtotal) * $request->discount_amount;
                    }
                    
                    $totalDiscountAmount = $itemDiscountAmount + $overallDiscountAmount;
                    $discountedSubtotal = $baseSubtotal - $totalDiscountAmount;
                    
                    // Use provided values or calculate if not provided
                    $taxRate = $item['tax_rate'] ?? $taxCategory->rate;
                    $taxAmount = $item['tax_amount'] ?? (($discountedSubtotal * $taxRate) / 100);
                    $grandTotal = $item['grand_total'] ?? ($discountedSubtotal + $taxAmount);

                    $itemData = [
                        'product_assembly_id' => $productAssemblyId,
                        'raw_product_id' => $rawProductId,
                        'capacity' => $item['capacity'] ?? null,
                        'quantity' => $item['quantity'],
                        'sale_price' => $item['sale_price'],
                        'tax_category_id' => $taxCategory->id,
                        'tax_rate' => $taxRate,
                        'tax_amount' => round($taxAmount, 2),
                        'grand_total' => round($grandTotal, 2),
                    ];

                    // Add sub_total if column exists
                    if (Schema::hasColumn('quotation_items', 'sub_total')) {
                        $itemData['sub_total'] = $item['sub_total'] ?? $baseSubtotal;
                    }

                    // Add description if column exists
                    if (Schema::hasColumn('quotation_items', 'description')) {
                        $itemData['description'] = $item['description'] ?? null;
                    }

                    // Add discount_amount if column exists
                    if (Schema::hasColumn('quotation_items', 'discount_amount')) {
                        $itemData['discount_amount'] = round($totalDiscountAmount, 2);
                    }

                    // Add discount_type and discount_value if columns exist
                    if (Schema::hasColumn('quotation_items', 'discount_type')) {
                        $itemData['discount_type'] = $item['discount_type'] ?? null;
                    }
                    if (Schema::hasColumn('quotation_items', 'discount_value')) {
                        $itemData['discount_value'] = $item['discount_value'] ?? null;
                    }

                    $quotation->quotationItems()->create($itemData);
                }
            } else {
                throw new \Exception('Invalid quotation type');
            }

            return $quotation;
        }, 'Quotation stored successfully', 'Quotation stored failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(Quotation $quotation)
    {
        return $this->doDBTransaction(function () use ($quotation) {
            return Quotation::query()
                ->with(['quotationItems', 'salesman', 'customer', 'contactPerson'])
                ->find($quotation->id);
        }, 'Quotation retrieved successfully', 'Failed to retrieve quotation');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Quotation $quotation)
    {
        return $this->doDBTransaction(function () use ($quotation) {
            return Quotation::query()
                ->with(['fillings', 'quotationItems', 'salesman', 'customer', 'contactPerson'])
                ->find($quotation->id);
        }, 'Quotation retrieved successfully', 'Failed to retrieve quotation');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Quotation $quotation)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Quotation $quotation)
    {
        //
    }

    public function pendingQuotation(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {

            $quotations = Quotation::with(['quotationItems.deliveryNoteItems', 'quotationItems.product', 'quotationItems.formulation'])
                ->where('customer_id', $request->customer_id)
                ->where('contact_person_id', $request->contact_person_id)
                ->where('quotation_for', $request->quotation_for)
                ->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
                ->orderBy('created_at', 'desc')
                ->get();

        Log::info($quotations);

        	
            $updatedQuotations = [];
            foreach ($quotations as $quotation) {
                $arr = [];
                foreach ($quotation->quotationItems as $item) {
                    $stock = ProductStock::withoutGlobalScopes()
                        ->where('quantity', '>', 0);

                    if ($request->quotation_for == 1) {
                        // For finished goods, use product_assembly_id (formulation_id is converted to product_assembly_id)
                        if ($item->product_assembly_id) {
                            $stock = $stock
                                ->where('stock_type', 'finish_goods')
                                ->where('product_assembly_id', $item->product_assembly_id);
                        } elseif ($item->formulation_id) {
                            // If only formulation_id exists, use product_assembly_id from the same record
                            $stock = $stock
                                ->where('stock_type', 'finish_goods')
                                ->where('product_assembly_id', $item->formulation_id);
                        }
                    } else {
                        $stock = $stock
                            ->where('stock_type', 'raw_product')
                            ->where('raw_product_id', $item->raw_product_id);
                    }

                    $stock = $stock->get();
                    
                    if (sizeof($stock) > 0) {
                        // Use [] instead of $arr[$i] to append items sequentially to the array
                        $arr[] = [
                            "id" => $item->id,
                            "company_id" => $item->company_id,
                            "branch_id" => $item->branch_id,
                            "quotation_id" => $item->quotation_id,
                            "quotation_code" => $quotation->quotation_code,
                            "product_assembly_id" => $item->product_assembly_id,
                            "product_assembly" => ProductAssembly::query()->find($item->product_assembly_id),
                            "raw_product_id" => $item->raw_product_id,
                            "product" => $item->product,
                            "capacity" => $item->capacity,
                            "quantity" => $item->quantity, // updated quantity
                            "sale_price" => $item->sale_price,
                            "tax_category_id" => $item->tax_category_id,
                            "tax_rate" => $item->tax_rate,
                            "tax_amount" => $item->tax_amount,
                            "grand_total" => $item->grand_total,
                            "created_by" => $item->created_by,
                            "updated_by" => $item->updated_by,
                            "created_at" => $item->created_at,
                            "updated_at" => $item->updated_at,
                            "deleted_at" => $item->deleted_at,
                            "stock" => $stock
                        ];
                    }
                }
                if (sizeof($arr) > 0) {
                    $updatedQuotations[] = [
                        "id" => $quotation->id,
                        "quotation_code" => $quotation->quotation_code,
                        "quotation_for" => $quotation->quotation_for,
                        "receipt_delivery_due_days" => $quotation->receipt_delivery_due_days,
                        "delivery_due_in_days" => $quotation->delivery_due_in_days,
                        "delivery_due_date" => $quotation->delivery_due_date,
                        "salesman_id" => $quotation->salesman_id,
                        "print_as_performa" => $quotation->print_as_performa,
                        "customer_id" => $quotation->customer_id,
                        "discount_amount" => $quotation->discount_amount,
                        "contact_person_id" => $quotation->contact_person_id,
                        "terms_conditions" => $quotation->terms_conditions,
                        "status" => $quotation->status,
                        "created_by" => $quotation->created_by,
                        "updated_by" => $quotation->updated_by,
                        "created_at" => $quotation->created_at,
                        "updated_at" => $quotation->updated_at,
                        "deleted_at" => $quotation->deleted_at,
                        "quotation_items" => $arr, // updated quotation items
                    ];
                }
            }

            return $updatedQuotations;

        }, 'Pending Quotation retrieved successfully', 'Failed to retrieve pending quotation');
    }

    public function printQuotations(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $quotations = Quotation::query()
                ->with(['quotationItems', 'salesman', 'customer', 'contactPerson', 'createdBy', 'updatedBy'])
                ->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'Quotation Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Quotation Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($quotations as $quotation) {
                $this->recordActivity($quotation, $message, $event);
            }
            return $quotations;
        }, 'Quotation printed successfully', 'Failed to print quotation');
    }

    public function getQuotationsWithoutSaleInvoice(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $quotations = Quotation::query()
                ->with(['salesman', 'customer', 'contactPerson', 'createdBy', 'updatedBy'])
                ->whereNull('sale_invoice_id'); // Filter for quotations where sale_invoice_id is null
                
                if ($request->has('status')) {
                    $quotations->where('status', $request->status);
                }
                
            return $quotations->get();
        }, 'Quotations retrieved successfully', 'Failed to retrieve quotations');
    }

    /**
     * Update a quotation with a sale order ID
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateSaleOrder(Request $request, $id)
    {
        return $this->doDBTransaction(function () use ($request, $id) {
            $request->validate([
                'sale_order_id' => 'required|exists:sale_orders,id',
            ]);
            
            $quotation = Quotation::findOrFail($id);
            
            // Check if sale_order_id column exists
            if (Schema::hasColumn('quotations', 'sale_order_id')) {
                $quotation->sale_order_id = $request->sale_order_id;
                $quotation->status = 'Processed'; // Update status when converted to Sales Order
                $quotation->save();
            } else {
                // If column doesn't exist, just return success but log a warning
                Log::warning("Attempted to update quotation #{$id} with sale_order_id, but the column doesn't exist");
            }
            
            return $quotation;
        }, 'Quotation updated successfully with sale order ID', 'Failed to update quotation with sale order ID');
    }

    /**
     * Update quotation status
     * 
     * @param Request $request
     * @param Quotation $quotation
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateStatus(Request $request, Quotation $quotation)
    {
        return $this->doDBTransaction(function () use ($request, $quotation) {
            $request->validate([
                'status' => 'required|in:Pending,Processed,Completed',
            ]);
            
            $quotation->status = $request->status;
            $quotation->save();
            
            return $quotation->load(['salesman', 'customer', 'contactPerson', 'saleOrder', 'deliveryNote']);
        }, 'Quotation status updated successfully', 'Failed to update quotation status');
    }
}
