<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CreditNoteSaleInvoice extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Credit Note Sale Invoice created',
            'updated' => 'Credit Note Sale Invoice updated',
            'deleted' => 'Credit Note Sale Invoice deleted',
            'restored' => 'Credit Note Sale Invoice restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function creditNote()
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }
}
