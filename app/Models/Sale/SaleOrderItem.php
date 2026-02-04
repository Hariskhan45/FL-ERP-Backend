<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleOrderItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Sale Order Item created',
            'updated' => 'Sale Order Item updated',
            'deleted' => 'Sale Order Item deleted',
            'restored' => 'Sale Order Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function saleOrder()
    {
        return $this->belongsTo(SaleOrder::class, 'sale_order_id', 'id');
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id', 'id');
    }

    public function formulation()
    {
        return $this->belongsTo(Formulation::class);
    }

    /**
     * Accessor for product_assembly_id to fallback to formulation_id
     * This ensures backward compatibility with frontend which expects product_assembly_id
     */
    public function getProductAssemblyIdAttribute($value)
    {
        return $value ?? $this->attributes['formulation_id'] ?? null;
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }
}
