<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleInvoiceItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Sale Invoice Item created',
            'updated' => 'Sale Invoice Item updated',
            'deleted' => 'Sale Invoice Item deleted',
            'restored' => 'Sale Invoice Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'sale_invoice_id', 'id');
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

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }

    /**
     * Get the filling record associated with this sale invoice item
     */
    public function filling()
    {
        return $this->belongsTo(Filling::class, 'filling_id', 'id');
    }

    /**
     * Get the production record associated with this sale invoice item
     */
    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id', 'id');
    }

    /**
     * Get the batch allocations for this sale invoice item.
     * These track which production batches were used to fulfill this sale (FIFO).
     */
    public function batchAllocations()
    {
        return $this->hasMany(SaleItemBatchAllocation::class, 'sale_invoice_item_id');
    }

    /**
     * Get the total allocated quantity from all batches.
     */
    public function getTotalAllocatedAttribute(): float
    {
        return $this->batchAllocations()->sum('allocated_quantity');
    }

    /**
     * Get the capacity label (e.g., "10kg/drum").
     */
    public function getCapacityLabelAttribute(): ?string
    {
        if ($this->capacity_per_unit) {
            return $this->capacity_per_unit;
        }

        if ($this->capacity_value && $this->capacity_unit) {
            return "{$this->capacity_value}{$this->capacity_unit}";
        }

        return null;
    }
}
