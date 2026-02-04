<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Filling;
use App\Models\Manufacturing\ProductAssembly;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CreditNoteItem extends BaseModel
{
    use HasFactory;

    protected $with = ['productAssembly', 'rawProduct', 'saleInvoice', 'taxCategory'];
    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'quantity' => 'float',
        'returned_quantity' => 'float',
        'retail_price' => 'float',
        'tax_rate' => 'float',
        'tax_amount' => 'float',
        'discount_amount_rate' => 'float',
        'total_cost' => 'float',
        'capacity' => 'float',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Credit Note Item created',
            'updated' => 'Credit Note Item updated',
            'deleted' => 'Credit Note Item deleted',
            'restored' => 'Credit Note Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the associated tax category.
     */
    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class);
    }

    /**
     * Get the associated product assembly.
     */
    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class);
    }

    /**
     * Get the associated raw product.
     */
    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class);
    }

    /**
     * Get the associated sale invoice.
     */
    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }

    /**
     * Get the associated filling.
     */
    public function filling()
    {
        return $this->belongsTo(Filling::class);
    }

    /**
     * Get the credit note this item belongs to.
     */
    public function creditNote()
    {
        return $this->belongsTo(CreditNote::class);
    }

    /**
     * Get the total amount for this credit note item
     * 
     * @return float
     */
    public function getTotalAmountAttribute()
    {
        return ($this->retail_price * $this->returned_quantity) + $this->tax_amount;
    }
}
