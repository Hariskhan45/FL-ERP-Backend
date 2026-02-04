<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\General\ContactPerson;
use App\Models\LogisticsPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SaleInvoice extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'branch_id',
        'sale_invoice_code',
        'invoice_for',
        'quotation_id',
        'sale_order_id',
        'invoice_date',
        'is_credit_invoice',
        'is_proforma_invoice',
        'po_number',
        'payment_reference',
        'due_date',
        'payment_terms',
        'customer_id',
        'contact_person_id',
        'salesman_id',
        'total_amount',
        'terms_conditions',
        'status',
        'is_active',
        'customer_type',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_trn',
        'customer_address',
        'is_overall_discount',
        'discount_amount',
        'no_of_revision',
        'is_revised',
        'is_delivery_note_based',
        'skip_stock_update',
        'skip_accounting_transaction',
        'delivery_note_ids',
        'incoterm',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_credit_invoice' => 'boolean',
        'is_proforma_invoice' => 'boolean',
        'is_active' => 'boolean',
        'is_overall_discount' => 'boolean',
        'is_revised' => 'boolean',
        'is_delivery_note_based' => 'boolean',
        'skip_stock_update' => 'boolean',
        'skip_accounting_transaction' => 'boolean',
    ];

//    protected $appends = ['delivery_notes'];
//    protected $with = ['deliveryNoteSaleInvoices'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Sale Invoice created',
            'updated' => 'Sale Invoice updated',
            'deleted' => 'Sale Invoice deleted',
            'restored' => 'Sale Invoice restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }

    public function salesman()
    {
        return $this->belongsTo(User::class, 'salesman_id');
    }

    public function saleOrder()
    {
        return $this->belongsTo(\App\Models\Sale\SaleOrder::class, 'sale_order_id');
    }

//    public function scopeDeliveryNotesAttribute($query)
//    {
////        $deliveryNoteIds = explode(',', $this->delivery_note_ids);
////        return DeliveryNote::query()->whereIn('id', $deliveryNoteIds)->get();
//        return $query->hasMany(DeliveryNoteSaleInvoice::class, 'sale_invoice_id')->with('deliveryNote');
//    }

    public function deliveryNoteSaleInvoices()
    {
        return $this->hasMany(DeliveryNoteSaleInvoice::class, 'sale_invoice_id')->with('deliveryNote');
    }

    public function creditNoteSaleInvoice()
    {
        return $this->hasMany(CreditNoteSaleInvoice::class, 'sale_invoice_id');
    }

    public function customerPayments()
    {
        return $this->hasMany(CustomerPaymentItem::class, 'sale_invoice_id');
    }

    public function saleInvoiceItems()
    {
        return $this->hasMany(SaleInvoiceItem::class, 'sale_invoice_id');
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function logisticsPayments()
    {
        return $this->morphMany(LogisticsPayment::class, 'source');
    }
}
