<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DebitNoteVendorBill extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Debit Note Vendor Bill created',
            'updated' => 'Debit Note Vendor Bill updated',
            'deleted' => 'Debit Note Vendor Bill deleted',
            'restored' => 'Debit Note Vendor Bill restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function debitNote()
    {
        return $this->belongsTo(DebitNote::class);
    }
}
