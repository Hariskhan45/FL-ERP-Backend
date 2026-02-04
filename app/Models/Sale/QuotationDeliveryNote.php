<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class QuotationDeliveryNote extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Quotation Delivery Note created',
            'updated' => 'Quotation Delivery Note updated',
            'deleted' => 'Quotation Delivery Note deleted',
            'restored' => 'Quotation Delivery Note restored',
            default => parent::getActivityMessage($event),
        };
    }
}
