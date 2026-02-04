<?php

namespace App\Models\Purchase;

use App\Models\Asset\Vehicle;
use App\Models\BaseModel;
use App\Models\Finance\Currency;
use App\Models\Admin\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LocalPurchaseOrder extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'po_number', 'po_type', 'internal_document_number', 'currency_id',
        'requested_by_id', 'is_overall_discount', 'receiving_location',
        'received_by_id', 'delivered_by', 'delivery_instructions',
        'shipping_method', 'vendor_type', 'vendor_id', 'vendor_representative_id',
        'walk_in_name', 'walk_in_email', 'walk_in_phone', 'walk_in_trn',
        'walk_in_address', 'payment_terms_in_days', 'terms_conditions',
        'user_id', 'department_id', 'designation_id', 'status',
        'delivery_due_in_days', 'delivery_due_date', 'description', 'type', 'generation_type',
        'converted_to_bill_at', 'converted_bill_id', 'converted_grn_id', 'all_items_received'
    ];
    
    protected $appends = ['processedRawMaterials', 'vendor_info', 'can_convert_to_grn'];
    protected $with = [
        'vendor', 'user', 'vehicle', 'vendorRepresentative', 
        'requestedBy', 'receivedBy', 'linkedPurchaseRequisitions'
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Local Purchase Order created',
            'updated' => 'Local Purchase Order updated',
            'deleted' => 'Local Purchase Order deleted',
            'restored' => 'Local Purchase Order restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function rawMaterials()
    {
        return $this->hasMany(LocalPurchaseOrderItem::class, 'local_purchase_order_id', 'id');
    }

    public function serviceItems()
    {
        return $this->hasMany(LocalPurchaseOrderService::class, 'local_purchase_order_id', 'id')->with(['taxCategory', 'asset']);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->with('employee');
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by_id')->with('employee');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by_id')->with('employee');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class)->with(['thumbnail', 'createdBy']);
    }

    public function vendorRepresentative()
    {
        return $this->belongsTo(VendorRepresentative::class, 'vendor_representative_id', 'id')->with(['vendor', 'thumbnail', 'country', 'state', 'city']);
    }

    public function goodReceivedNotesItems()
    {
        return $this->hasMany(GoodReceiveNoteItem::class, 'local_purchase_order_id', 'id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function getProcessedRawMaterialsAttribute()
    {
//        $rawProducts = $this->rawMaterials;
//        $modifiedRawProducts = [];
//
//        if ($this->goodReceiveNote) {
//            // Group all received products by their raw_product_id and sum their received quantities
//            $allReceivedProducts = GoodReceiveNote::query()
//                ->where('local_purchase_order_id', $this->id)
//                ->with('rawProducts')
//                ->get()
//                ->pluck('rawProducts')
//                ->flatten(); // This will get all rawProducts from all related GoodReceiveNotes
//
//            // Group all received products by their raw_product_id and sum their received quantities
//            $receivedQuantities = $allReceivedProducts
//                ->groupBy('raw_product_id')
//                ->map(function ($receivedProductsGroup) {
//                    return $receivedProductsGroup->sum('received_quantity');
//                });
//
//            // Process each raw product
//            foreach ($rawProducts as $rawProduct) {
//                $receivedQuantity = $receivedQuantities[$rawProduct->raw_product_id] ?? 0;
//
//                // Calculate the remaining quantity considering all receipts
//                $quantityRemaining = $rawProduct->quantity - $receivedQuantity;
//                $taxAmount = $quantityRemaining * $rawProduct->unit_price * $rawProduct->tax_rate / 100;
//                $discountAmount = $quantityRemaining * $rawProduct->unit_price * $rawProduct->discount_value / 100;
//
//                // Update the raw product's properties
//                $rawProduct->quantity = $quantityRemaining;
//                $rawProduct->total_price = $quantityRemaining * $rawProduct->unit_price;
//                $rawProduct->tax_amount = $taxAmount;
//                $rawProduct->sub_total = $quantityRemaining * $rawProduct->unit_price + $taxAmount;
//                $rawProduct->discount_amount = $discountAmount;
//                $rawProduct->grand_total = $rawProduct->sub_total - $discountAmount;
//
//                // Add the modified raw product to the list
//                $modifiedRawProducts[] = $rawProduct;
//            }
//        } else {
//            // If there is no goodReceiveNote, return the original quantities
//            $modifiedRawProducts = $rawProducts;
//        }

//        return $modifiedRawProducts;
        return '';
    }

    public function linkedPurchaseRequisitions()
    {
        return $this->hasMany(PrLpo::class, 'local_purchase_order_id', 'id');
    }

    public function getVendorInfoAttribute()
    {
        if ($this->vendor_type === 'walk_in') {
            return [
                'type' => 'walk_in',
                'name' => $this->walk_in_name,
                'email' => $this->walk_in_email,
                'phone' => $this->walk_in_phone,
                'trn' => $this->walk_in_trn,
                'address' => $this->walk_in_address,
            ];
        } else {
            return [
                'type' => 'existing',
                'vendor' => $this->vendor,
            ];
        }
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'source');
    }

    public function convertedVendorBill()
    {
        return $this->belongsTo(VendorBill::class, 'converted_bill_id');
    }

    public function convertedGoodReceiveNote()
    {
        return $this->belongsTo(GoodReceiveNote::class, 'converted_grn_id');
    }

    public function getCanConvertToGrnAttribute()
    {
        // Cannot convert if already converted to GRN
        if ($this->converted_grn_id) {
            return false;
        }

        // Cannot convert if status is completed (all items fully received)
        if ($this->status === 'Completed') {
            return false;
        }

        // Check if there are any items that can still be received
        $hasReceivableItems = $this->rawMaterials()
            ->whereRaw('quantity > received_quantity')
            ->exists();

        return $hasReceivableItems;
    }

}
