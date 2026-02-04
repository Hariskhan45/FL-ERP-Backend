<?php

namespace App\Models\Inventory;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Unit extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Unit created',
            'updated' => 'Unit updated',
            'deleted' => 'Unit deleted',
            'restored' => 'Unit restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }
}
