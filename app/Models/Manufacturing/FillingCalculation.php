<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FillingCalculation extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Filling Calculation created',
            'updated' => 'Filling Calculation updated',
            'deleted' => 'Filling Calculation deleted',
            'restored' => 'Filling Calculation restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function filling()
    {
        return $this->belongsTo(Filling::class, 'filling_id');
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id');
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }
}
