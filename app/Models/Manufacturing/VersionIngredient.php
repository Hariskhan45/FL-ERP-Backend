<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\FormulationVersion;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VersionIngredient extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Version Ingredient created',
            'updated' => 'Version Ingredient updated',
            'deleted' => 'Version Ingredient deleted',
            'restored' => 'Version Ingredient restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function formulation()
    {
        return $this->belongsTo(Formulation::class, 'formulation_id');
    }

    public function version()
    {
        return $this->belongsTo(FormulationVersion::class, 'version_id');
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function subunit()
    {
        return $this->belongsTo(Unit::class, 'subunit_id');
    }

    public function getCostAttribute($value)
    {
        return number_format($value, 2);
    }

    public function getTotalAttribute($value)
    {
        return number_format($value, 2);
    }
}