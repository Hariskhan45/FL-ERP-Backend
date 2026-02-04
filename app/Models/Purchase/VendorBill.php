<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\AccountTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\LogisticsPayment;

class VendorBill extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'bill_number',
        'bill_type',
        'bill_date',
        'pr_number',
        'po_number',
        'pr_id',
        'po_id',
        'local_purchase_order_id',
        'bill_reference',
        'internal_document_no',
        'currency',
        'requested_by',
        'is_overall_discount',
        'discount_amount',
        'payment_terms_days',
        'location',
        'received_by',
        'delivered_by',
        'shipping_method',
        'incoterm',
        'delivery_instructions',
        'vendor_id',
        'vendor_type',
        'vendor_name',
        'vendor_email',
        'vendor_phone',
        'vendor_trn',
        'vendor_country_id',
        'vendor_state_id',
        'vendor_city_id',
        'vendor_address',
        'vendor_postal_code',
        'good_receive_note_ids',
        'terms_conditions',
        'selected_pr',
        'selected_lpo',
        'status',
        'bill_amount',
        'due_date',
        'payment_terms',
        'vendor_representative_id',
        'is_grn_based',
        'skip_stock_update',
        'skip_accounting_transaction'
    ];

    protected $casts = [
        'bill_date' => 'date',
        'due_date' => 'date',
        'is_overall_discount' => 'boolean',
        'discount_amount' => 'decimal:2',
        'bill_amount' => 'decimal:2',
        'selected_pr' => 'array',
        'selected_lpo' => 'array',
        'is_grn_based' => 'boolean',
        'skip_stock_update' => 'boolean',
        'skip_accounting_transaction' => 'boolean',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Bill created',
            'updated' => 'Vendor Bill updated',
            'deleted' => 'Vendor Bill deleted',
            'restored' => 'Vendor Bill restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'id');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by', 'id')->with('employee');
    }

    public function vendorPayments()
    {
        return $this->hasMany(VendorPaymentItem::class, 'vendor_bill_id', 'id');
    }

    public function goodReceiveNoteVendorBill()
    {
        return $this->hasMany(GoodReceiveNoteVendorBill::class, 'vendor_bill_id', 'id')->with('goodReceiveNote.rawProducts');
    }

    public function VendorPaymentItem()
    {
        return $this->hasMany(VendorPaymentItem::class, 'vendor_bill_id', 'id');
    }

    public function debitNoteVendorBill()
    {
        return $this->hasMany(DebitNoteVendorBill::class, 'vendor_bill_id', 'id')->with('debitNote');
    }

    public function transactions()
    {
        return $this->morphMany(AccountTransaction::class, 'source');
    }

    public function vendorRepresentative()
    {
        return $this->belongsTo(VendorRepresentative::class, 'vendor_representative_id', 'id');
    }

    public function vendorBillItems()
    {
        return $this->hasMany(VendorBillItem::class, 'vendor_bill_id', 'id');
    }

    // New relationships for PO and PR linking
    public function purchaseRequisition()
    {
        return $this->belongsTo(PurchaseRequisition::class, 'pr_id', 'id');
    }

    public function localPurchaseOrder()
    {
        return $this->belongsTo(LocalPurchaseOrder::class, 'po_id', 'id');
    }

    public function convertedFromLpo()
    {
        return $this->belongsTo(LocalPurchaseOrder::class, 'local_purchase_order_id', 'id');
    }

    public function logisticsPayments()
    {
        return $this->morphMany(LogisticsPayment::class, 'source');
    }
}
