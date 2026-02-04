<?php

namespace App\Models\Purchase;

use App\Models\Asset\Asset;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseRequisitionService extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Purchase Requisition Service created',
            'updated' => 'Purchase Requisition Service updated',
            'deleted' => 'Purchase Requisition Service deleted',
            'restored' => 'Purchase Requisition Service restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function purchaseRequisition()
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id', 'id');
    }

    public function getAssetIdsAttribute($value)
    {
        return collect(explode(',', $value))->map(function ($id) {
            return Asset::query()->find($id);
        });
    }
}
