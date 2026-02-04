<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Purchase\GoodReceiveNote;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorBillItem extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'vendor_bill_id',
        'product_assembly_id',
        'raw_product_id',
        'description',
        'capacity',
        'quantity',
        'received_quantity',
        'purchase_price',
        'discount_amount',
        'sub_total',
        'tax_category_id',
        'tax_rate',
        'tax_amount',
        'grand_total',
        'grn_id'
    ];

    protected $casts = [
        'capacity' => 'decimal:2',
        'quantity' => 'decimal:2',
        'received_quantity' => 'decimal:2',
        'purchase_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'sub_total' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Bill Item created',
            'updated' => 'Vendor Bill Item updated',
            'deleted' => 'Vendor Bill Item deleted',
            'restored' => 'Vendor Bill Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendorBill()
    {
        return $this->belongsTo(VendorBill::class, 'vendor_bill_id', 'id');
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id', 'id');
    }

    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }

    public function goodReceiveNote()
    {
        return $this->belongsTo(GoodReceiveNote::class, 'grn_id', 'id');
    }
} 