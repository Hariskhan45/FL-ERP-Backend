<?php

namespace App\Models\Warehouse;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductStock extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Product Stock created',
            'updated' => 'Product Stock updated',
            'deleted' => 'Product Stock deleted',
            'restored' => 'Product Stock restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id', 'id');
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function subUnit()
    {
        return $this->belongsTo(Unit::class, 'sub_unit_id', 'id');
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id', 'id');
    }

    public function productionByBatch()
    {
        return $this->belongsTo(Production::class, 'batch_number', 'batch_number');
    }
}
