<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class QuotationFillingCalculation extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Quotation Filling Calculation created',
            'updated' => 'Quotation Filling Calculation updated',
            'deleted' => 'Quotation Filling Calculation deleted',
            'restored' => 'Quotation Filling Calculation restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function product()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }
}
