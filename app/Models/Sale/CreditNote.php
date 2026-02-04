<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CreditNote extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'credit_note_date' => 'date',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Credit Note created',
            'updated' => 'Credit Note updated',
            'deleted' => 'Credit Note deleted',
            'restored' => 'Credit Note restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function creditNoteItems()
    {
        return $this->hasMany(CreditNoteItem::class, 'credit_note_id')->with('filling');
    }

    public function creditNoteSaleInvoices()
    {
        return $this->hasMany(CreditNoteSaleInvoice::class, 'credit_note_id');
    }

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
    
    /**
     * Get the sale invoices associated with this credit note.
     */
    public function saleInvoices()
    {
        return $this->hasManyThrough(
            SaleInvoice::class, 
            CreditNoteSaleInvoice::class,
            'credit_note_id', // Foreign key on credit_note_sale_invoices table
            'id', // Foreign key on sale_invoices table
            'id', // Local key on credit_notes table
            'sale_invoice_id' // Local key on credit_note_sale_invoices table
        );
    }
}
