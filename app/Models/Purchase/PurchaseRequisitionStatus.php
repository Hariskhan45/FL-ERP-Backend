<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseRequisitionStatus extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Purchase Requisition Status created',
            'updated' => 'Purchase Requisition Status updated',
            'deleted' => 'Purchase Requisition Status deleted',
            'restored' => 'Purchase Requisition Status restored',
            default => parent::getActivityMessage($event),
        };
    }
}
