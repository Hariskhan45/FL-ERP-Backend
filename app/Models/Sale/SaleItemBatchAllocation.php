<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Manufacturing\Production;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * SaleItemBatchAllocation Model
 * 
 * Tracks internal FIFO batch allocation for sales.
 * When a user sells X drums of a formula, this table tracks
 * which production batches were used to fulfill the order.
 * 
 * This is internal tracking only - not exposed to frontend.
 */
class SaleItemBatchAllocation extends BaseModel
{
    use HasFactory;

    protected $table = 'sale_item_batch_allocations';

    protected $fillable = [
        'sale_invoice_item_id',
        'production_id',
        'batch_number',
        'allocated_quantity',
        'unit_cost',
        'total_cost',
        'allocation_order',
        'notes',
    ];

    protected $casts = [
        'allocated_quantity' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
        'allocation_order' => 'integer',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Sale item batch allocation created',
            'updated' => 'Sale item batch allocation updated',
            'deleted' => 'Sale item batch allocation deleted',
            'restored' => 'Sale item batch allocation restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the sale invoice item this allocation belongs to.
     */
    public function saleInvoiceItem()
    {
        return $this->belongsTo(SaleInvoiceItem::class, 'sale_invoice_item_id');
    }

    /**
     * Get the production (batch) this allocation is from.
     */
    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }

    /**
     * Scope to get allocations for a specific sale invoice item.
     */
    public function scopeForSaleItem($query, int $saleInvoiceItemId)
    {
        return $query->where('sale_invoice_item_id', $saleInvoiceItemId);
    }

    /**
     * Scope to get allocations for a specific production.
     */
    public function scopeForProduction($query, int $productionId)
    {
        return $query->where('production_id', $productionId);
    }

    /**
     * Get total allocated quantity for a production.
     */
    public static function getTotalAllocatedForProduction(int $productionId): float
    {
        return static::where('production_id', $productionId)
            ->sum('allocated_quantity');
    }
}
