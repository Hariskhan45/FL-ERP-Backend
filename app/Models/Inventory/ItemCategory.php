<?php

namespace App\Models\Inventory;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ItemCategory extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Item Category created',
            'updated' => 'Item Category updated',
            'deleted' => 'Item Category deleted',
            'restored' => 'Item Category restored',
            default => parent::getActivityMessage($event),
        };
    }
}
