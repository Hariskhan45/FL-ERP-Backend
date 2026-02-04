<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FillingQuantityDetail extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Filling Quantity Detail created',
            'updated' => 'Filling Quantity Detail updated',
            'deleted' => 'Filling Quantity Detail deleted',
            'restored' => 'Filling Quantity Detail restored',
            default => parent::getActivityMessage($event),
        };
    }
}
