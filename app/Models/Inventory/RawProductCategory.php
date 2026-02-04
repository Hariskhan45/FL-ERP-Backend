<?php

namespace App\Models\Inventory;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RawProductCategory extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Raw Product Category created',
            'updated' => 'Raw Product Category updated',
            'deleted' => 'Raw Product Category deleted',
            'restored' => 'Raw Product Category restored',
            default => parent::getActivityMessage($event),
        };
    }
}
