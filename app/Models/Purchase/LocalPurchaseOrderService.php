<?php

namespace App\Models\Purchase;

use App\Models\Asset\Asset;
use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LocalPurchaseOrderService extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Local Purchase Order Service created',
            'updated' => 'Local Purchase Order Service updated',
            'deleted' => 'Local Purchase Order Service deleted',
            'restored' => 'Local Purchase Order Service restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function localPurchaseOrder()
    {
        return $this->belongsTo(LocalPurchaseOrder::class, 'local_purchase_order_id', 'id');
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class, 'asset_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }
}
