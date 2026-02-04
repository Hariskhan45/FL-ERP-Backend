<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BatchSalePrice extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'batch_sale_prices';

    protected $fillable = [
        'company_id',
        'branch_id',
        'production_id',
        'batch_number',
        'raw_product_id',
        'capacity',
        'cost_per_unit',
        'sale_price',
        'is_price_set',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'capacity' => 'decimal:2',
        'cost_per_unit' => 'decimal:4',
        'sale_price' => 'decimal:4',
        'is_price_set' => 'boolean',
    ];

    /**
     * Get the production that owns this sale price.
     */
    public function production()
    {
        return $this->belongsTo(\App\Models\Manufacturing\Production::class);
    }

    /**
     * Get the raw product (packaging material) for this sale price.
     */
    public function rawProduct()
    {
        return $this->belongsTo(\App\Models\Inventory\RawProduct::class);
    }

    /**
     * Scope to find sale price for a specific batch item.
     */
    public function scopeForBatchItem($query, $productionId, $rawProductId, $capacity)
    {
        return $query->where('production_id', $productionId)
                     ->where('raw_product_id', $rawProductId)
                     ->where('capacity', $capacity);
    }

    /**
     * Scope to find all sale prices for a production.
     */
    public function scopeForProduction($query, $productionId)
    {
        return $query->where('production_id', $productionId);
    }

    /**
     * Check if all items in a production have prices set.
     */
    public static function allPricesSetForProduction($productionId)
    {
        $items = self::forProduction($productionId)->get();
        
        if ($items->isEmpty()) {
            return false;
        }
        
        return $items->every(fn($item) => $item->is_price_set);
    }
}
