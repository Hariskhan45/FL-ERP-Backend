<?php

namespace App\Models\Inventory;

use App\Models\BaseModel;
use App\Models\General\Upload;
use App\Models\Manufacturing\ProductAssemblyItem;
use App\Models\Purchase\DebitNoteItem;
use App\Models\Purchase\PurchaseRequisitionItem;
use App\Models\Warehouse\ProductStock;
use App\Models\Workspace\Company;
use App\Models\Workspace\CompanyBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Log;

class RawProduct extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $appends = ['valuated_unit_price', 'opening_valuated_unit_price', 'sale_valuated_unit_price', 'used', 'stock_quantity', 'raw_stock_quantity', 'finished_goods_quantity', 'full_capacity_label'];
    protected $with = ['rawProductCategory', 'unit'];

    /**
     * Get the full capacity label for filling materials.
     * Example: "10kg/drum" or "5L/container"
     */
    public function getFullCapacityLabelAttribute(): ?string
    {
        if (!$this->capacity_value) {
            return null;
        }
        
        $unit = $this->capacity_unit ?? 'kg';
        return "{$this->capacity_value}{$unit}";
    }

    /**
     * Check if this is a filling/packing material with capacity.
     */
    public function isFillingMaterial(): bool
    {
        return in_array($this->product_type, ['filling-material', 'packing-material']) 
            && $this->capacity_value > 0;
    }

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Raw Product created',
            'updated' => 'Raw Product updated',
            'deleted' => 'Raw Product deleted',
            'restored' => 'Raw Product restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function getValuatedUnitPriceAttribute()
    {
//        return getValuatedUnitPrice($this->id, 'opening_price');
        return 0;
    }

    public function getOpeningValuatedUnitPriceAttribute()
    {
//        return getValuatedUnitPrice($this->id, 'opening_price');
        return 0;
    }

    public function getSaleValuatedUnitPriceAttribute()
    {
//        return getValuatedUnitPrice($this->id, 'sale_price');
        return 0;
    }

    public function getStockQuantityAttribute()
    {
        // Return SUM of all stock quantities for this raw product (all types combined)
        // For backward compatibility - use raw_stock_quantity or finished_goods_quantity for specific types
        return ProductStock::query()->where('raw_product_id', $this->id)->sum('quantity');
    }

    /**
     * Get only raw material stock (purchased inventory, available for production)
     * Use this for Raw Materials Report
     */
    public function getRawStockQuantityAttribute()
    {
        return ProductStock::query()
            ->where('raw_product_id', $this->id)
            ->where('stock_type', 'raw_product')
            ->sum('quantity');
    }

    /**
     * Get only finished goods stock (packaged products, ready for sale)
     * Use this for Sale Invoice selection
     */
    public function getFinishedGoodsQuantityAttribute()
    {
        return ProductStock::query()
            ->where('raw_product_id', $this->id)
            ->where('stock_type', 'finish_goods')
            ->sum('quantity');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function subUnit()
    {
        return $this->belongsTo(Unit::class, 'sub_unit_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id', 'id');
    }

    public function getUsedAttribute()
    {
        $items = ProductAssemblyItem::query()->where('raw_product_id', $this->id)->count();
        $purchaseRequisitions = PurchaseRequisitionItem::query()->where('raw_product_id', $this->id)->count();
        return $items + $purchaseRequisitions > 0;
    }

    public function companyDetail()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function branchDetail()
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id');
    }

    public function rawProductCategory()
    {
        return $this->belongsTo(RawProductCategory::class, 'raw_product_category_id');
    }

    public function debitNoteItems()
    {
        return $this->hasMany(DebitNoteItem::class, 'raw_product_id');
    }

    public function debitNotes()
    {
        return $this->hasManyThrough(
            \App\Models\Purchase\DebitNote::class,
            DebitNoteItem::class,
            'raw_product_id', // Foreign key on debit_note_items table
            'id', // Foreign key on debit_notes table
            'id', // Local key on raw_products table
            'debit_note_id' // Local key on debit_note_items table
        )->withoutGlobalScopes()->with([
            'debitNoteItems.product', 
            'debitNoteItems.taxCategory',
            'vendor', 
            'returnedBy'
        ]);
    }
}
