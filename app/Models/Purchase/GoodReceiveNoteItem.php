<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GoodReceiveNoteItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['unit', 'taxCategory', 'rawProduct', 'purchaseRequisition.employee', 'localPurchaseOrder', 'localPurchaseOrderItem'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Good Receive Note Item created',
            'updated' => 'Good Receive Note Item updated',
            'deleted' => 'Good Receive Note Item deleted',
            'restored' => 'Good Receive Note Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function goodReceivedNote()
    {
        return $this->belongsTo(GoodReceiveNote::class, 'good_receive_note_id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class);
    }

    public function purchaseRequisition()
    {
        return $this->belongsTo(PurchaseRequisition::class);
    }

    public function localPurchaseOrder()
    {
        return $this->belongsTo(LocalPurchaseOrder::class);
    }

    public function localPurchaseOrderItem()
    {
        return $this->belongsTo(LocalPurchaseOrderItem::class, 'local_purchase_order_item_id');
    }
}
