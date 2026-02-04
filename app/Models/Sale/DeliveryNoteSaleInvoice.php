<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DeliveryNoteSaleInvoice extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Delivery Note Sale Invoice created',
            'updated' => 'Delivery Note Sale Invoice updated',
            'deleted' => 'Delivery Note Sale Invoice deleted',
            'restored' => 'Delivery Note Sale Invoice restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function deliveryNote()
    {
        return $this->belongsTo(DeliveryNote::class, 'delivery_note_id')->with('deliveryNoteItems');
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'sale_invoice_id');
    }
}
