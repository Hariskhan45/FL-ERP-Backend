<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DeliveryNoteItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['rawProduct', 'unit', 'taxCategory', 'productAssembly', 'filling', 'production', 'formulation'];

    // Explicitly define fillable fields to ensure description is included
    protected $fillable = [
        'delivery_note_id',
        'quotation_id',
        'production_id',
        'batch_number',
        'product_assembly_id',
        'formulation_id',
        'raw_product_id',
        'description',  // Make sure description is included
        'capacity',
        'quantity',
        'delivered_quantity',
        'sale_price',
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
            'created' => 'Delivery Note Item created',
            'updated' => 'Delivery Note Item updated',
            'deleted' => 'Delivery Note Item deleted',
            'restored' => 'Delivery Note Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }

    public function filling()
    {
        return $this->belongsTo(Filling::class, 'filling_id');
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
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

    public function deliveryNote()
    {
        return $this->belongsTo(DeliveryNote::class, 'delivery_note_id');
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

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }

}
