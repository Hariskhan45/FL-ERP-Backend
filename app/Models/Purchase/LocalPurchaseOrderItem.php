<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LocalPurchaseOrderItem extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'local_purchase_order_id', 'description', 'unit', 'quantity', 'unit_price',
        'total_price', 'discount_type', 'discount_amount_rate', 'sub_total',
        'tax_rate', 'tax_amount', 'grand_total', 'status', 'received_quantity',
        // Keep these for backward compatibility if needed
        'purchase_requisition_item_id', 'purchase_requisition_id', 'raw_product_id',
        'unit_id', 'tax_category_id'
    ];

    protected $with = ['localPurchaseOrder'];
    protected $appends = ['calculated_total_price'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Local Purchase Order Item created',
            'updated' => 'Local Purchase Order Item updated',
            'deleted' => 'Local Purchase Order Item deleted',
            'restored' => 'Local Purchase Order Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function getCalculatedTotalPriceAttribute()
    {
        return $this->quantity * $this->unit_price;
    }

    public function localPurchaseOrder()
    {
        return $this->belongsTo(LocalPurchaseOrder::class);
    }

    // Keep these relationships for backward compatibility if needed
    public function purchaseRequisition()
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id', 'id');
    }

    public function unitModel()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }
}
