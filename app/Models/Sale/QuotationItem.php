<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\ProductionItem;
use App\Models\Purchase\GoodReceiveNoteItem;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class QuotationItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['product', 'unit', 'taxCategory', 'productAssembly', 'filling', 'formulation'];

    // Explicitly define fillable fields to ensure description, sub_total and discount_amount are included
    protected $fillable = [
        'quotation_id',
        'product_assembly_id',
        'formulation_id',
        'raw_product_id',
        'description',
        'capacity',
        'quantity',
        'sale_price',
        'sub_total',
        'discount_amount',
        'discount_type',
        'discount_value',
        'tax_category_id',
        'tax_rate',
        'tax_amount',
        'grand_total'
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Quotation Item created',
            'updated' => 'Quotation Item updated',
            'deleted' => 'Quotation Item deleted',
            'restored' => 'Quotation Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id', 'id');
    }

    public function formulation()
    {
        return $this->belongsTo(Formulation::class);
    }

    public function filling()
    {
        return $this->belongsTo(Filling::class, 'filling_id', 'id');
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }

    public function deliveryNoteItems()
    {
        return $this->hasMany(DeliveryNoteItem::class, 'raw_product_id', 'raw_product_id');
    }

    public function goodReceiveNoteItems()
    {
        return $this->hasMany(GoodReceiveNoteItem::class, 'raw_product_id', 'raw_product_id');
    }

    public function productionItems()
    {
        return $this->hasMany(ProductionItem::class, 'raw_product_id', 'raw_product_id');
    }

    public function fillingCalculations()
    {
        return $this->hasMany(FillingCalculation::class, 'raw_product_id', 'raw_product_id');
    }

    /**
     * Accessor for product_assembly_id to fallback to formulation_id
     * This ensures backward compatibility with frontend which expects product_assembly_id
     */
    public function getProductAssemblyIdAttribute($value)
    {
        return $value ?? $this->attributes['formulation_id'] ?? null;
    }
}
