<?php

namespace App\Models\Purchase;

use App\Enums\StatusEnum;
use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseRequisitionItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $appends = ['request_quantity', 'processed_quantity', 'remaining_quantity', 'total_price'];
    
    protected $casts = [
        'status' => StatusEnum::class,
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Purchase Requisition Item created',
            'updated' => 'Purchase Requisition Item updated',
            'deleted' => 'Purchase Requisition Item deleted',
            'restored' => 'Purchase Requisition Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function getRequestQuantityAttribute()
    {
        $cleanedQuantity = str_replace(',', '', $this->quantity);
        return is_string($cleanedQuantity) ? floatval($cleanedQuantity) : $cleanedQuantity;
    }

    public function getProcessedQuantityAttribute()
    {
        return $this->localPurchaseOrderItem ? $this->localPurchaseOrderItem->quantity : 0;
    }

    public function getRemainingQuantityAttribute()
    {
      	$cleanedQuantity = str_replace(',', '', $this->quantity);
        $quantity = is_string($cleanedQuantity) ? floatval($cleanedQuantity) : $cleanedQuantity;
    	$processedQuantity = is_string($this->processed_quantity) ? floatval($this->processed_quantity) : $this->processed_quantity;

    	return max($quantity - $processedQuantity, 0);
    }

    public function getTotalPriceAttribute()
    {
        return $this->processed_quantity * $this->unit_price;
    }

    public function purchaseRequisition()
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id', 'id');
    }

    public function localPurchaseOrderItem()
    {
        return $this->belongsTo(LocalPurchaseOrderItem::class, 'purchase_requisition_id', 'purchase_requisition_id')->where('raw_product_id', $this->raw_product_id);
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function getUnitPriceAttribute($value)
    {
        return number_format($value, 2);
    }

    public function getQuantityAttribute($value)
    {
        return number_format($value, 2);
    }

    public function getSubTotalAttribute($value)
    {
        return number_format($value, 2);
    }
}
