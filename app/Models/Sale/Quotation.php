<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\General\ContactPerson;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Quotation extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    
    protected $fillable = [
        'quotation_code',
        'quotation_for',
        'receipt_delivery_due_days',
        'delivery_due_in_days',
        'delivery_due_date',
        'salesman_id',
        'is_proforma_invoice',
        'discount_amount',
        'is_overall_discount',
        'terms_conditions',
        'customer_id',
        'contact_person_id',
        'quotation_date',
        'po_number',
        'internal_document_no',
        'customer_type',
        'is_same_as_customer',
        'received_by',
        'delivery_country_id',
        'delivery_state_id',
        'delivery_city_id',
        'delivery_address',
        'delivery_zip_code',
        'shipping_terms',
        'shipping_method',
        'delivery_date',
        'status'
    ];

    protected $casts = [
        'status' => 'string',
        'is_overall_discount' => 'boolean',
        'is_proforma_invoice' => 'boolean',
        'is_same_as_customer' => 'boolean',
    ];

    protected $attributes = [
        'status' => 'Pending',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Quotation created',
            'updated' => 'Quotation updated',
            'deleted' => 'Quotation deleted',
            'restored' => 'Quotation restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function quotationItems()
    {
        return $this->hasMany(QuotationItem::class)->with('productAssembly.colorCode', 'product', 'unit', 'taxCategory');
    }

    public function deliveryNoteItems()
    {
        return $this->hasMany(DeliveryNoteItem::class, 'quotation_id', 'id');
    }

    public function salesman()
    {
        return $this->belongsTo(User::class, 'salesman_id', 'id')->with('employee');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id')->with('customerType', 'addresses', 'bankAccounts', 'contactPersons');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id', 'id')->where('relation_type', 2)->with('thumbnail', 'country', 'state', 'city', 'relatedTo');
    }

    public function deliveryNote()
    {
        return $this->hasMany(DeliveryNoteItem::class, 'quotation_id', 'id');
    }

    public function saleOrder()
    {
        return $this->belongsTo(SaleOrder::class, 'sale_order_id', 'id');
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'sale_invoice_id', 'id');
    }
}
