<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PrLpo extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'PR LPO created',
            'updated' => 'PR LPO updated',
            'deleted' => 'PR LPO deleted',
            'restored' => 'PR LPO restored',
            default => parent::getActivityMessage($event),
        };
    }
}
