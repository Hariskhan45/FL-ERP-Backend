<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FillingItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Filling Item created',
            'updated' => 'Filling Item updated',
            'deleted' => 'Filling Item deleted',
            'restored' => 'Filling Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }
}
