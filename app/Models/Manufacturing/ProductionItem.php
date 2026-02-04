<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductionItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production Item created',
            'updated' => 'Production Item updated',
            'deleted' => 'Production Item deleted',
            'restored' => 'Production Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function getCostAttribute($value)
    {
        return number_format($value, 2);
    }

    public function getTotalAttribute($value)
    {
        return number_format($value, 2);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }
}
