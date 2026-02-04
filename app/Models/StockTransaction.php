<?php

namespace App\Models;

use App\Models\Manufacturing\Production;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use App\Models\Inventory\RawProduct;

class StockTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_id',
        'stage_id',
        'stock_type',
        'product_id',
        'quantity_change',
        'transaction_date',
        'narration'
    ];

    protected $attributes = [
        'stock_type' => 'production',
        'quantity_change' => 0,
        'transaction_date' => null,
        'narration' => null,
    ];

    protected $casts = [
        'quantity_change' => 'decimal:3',
        'transaction_date' => 'date'
    ];

    /**
     * Get the production that owns the stock transaction.
     */
    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    /**
     * Get the pipeline stage for this transaction.
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class);
    }

    /**
     * Get the raw product for this transaction.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class, 'product_id');
    }
}
