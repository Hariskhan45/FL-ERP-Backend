<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\AccountTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DebitNote extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    
    protected $casts = [
        'vendor_bill_ids' => 'array',
        'debit_note_date' => 'date',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Debit Note created',
            'updated' => 'Debit Note updated',
            'deleted' => 'Debit Note deleted',
            'restored' => 'Debit Note restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function debitNoteItems()
    {
        return $this->hasMany(DebitNoteItem::class, 'debit_note_id');
    }

    public function debitNoteVendorBill()
    {
        return $this->hasMany(DebitNoteVendorBill::class, 'debit_note_id');
    }

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function transactions()
    {
        return $this->morphMany(AccountTransaction::class, 'source');
    }
}
