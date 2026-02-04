<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductionQuantityDetail extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production Quantity Detail created',
            'updated' => 'Production Quantity Detail updated',
            'deleted' => 'Production Quantity Detail deleted',
            'restored' => 'Production Quantity Detail restored',
            default => parent::getActivityMessage($event),
        };
    }
}
