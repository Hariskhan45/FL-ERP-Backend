<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use App\Models\Inventory\RawProduct;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DebitNoteItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Debit Note Item created',
            'updated' => 'Debit Note Item updated',
            'deleted' => 'Debit Note Item deleted',
            'restored' => 'Debit Note Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function debitNote()
    {
        return $this->belongsTo(DebitNote::class);
    }

    public function vendorBill()
    {
        return $this->belongsTo(VendorBill::class);
    }
    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }
}
