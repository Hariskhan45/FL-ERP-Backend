<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\Finance\Account;
use App\Models\Finance\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorPayment extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['vendorBillPaymentDetails', 'paymentMethod', 'payingAccount'];

    protected $fillable = [
        'payment_code',
        'payment_method_id',
        'payment_sub_method',
        'transaction_number',
        'account_number',
        'bank_id',
        'vendor_id',
        'reference_no',
        'payment_date',
        'total_paid',
        'discount_amount',
        'is_internal_transfer',
        'paying_account_id'
    ];

    protected $casts = [
        'payment_date' => 'date',
        'total_paid' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'is_internal_transfer' => 'boolean',
        'bank_id' => 'integer',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Payment created',
            'updated' => 'Vendor Payment updated',
            'deleted' => 'Vendor Payment deleted',
            'restored' => 'Vendor Payment restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function bill()
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by', 'id')->with('employee');
    }

    public function getPaymentAmountAttribute($value)
    {
        return number_format($value, 2);
    }

    public function getPaymentDateAttribute($value)
    {
        return date('d M, Y', strtotime($value));
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'id');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id', 'id');
    }

    public function vendorBillPaymentDetails()
    {
        return $this->hasMany(VendorPaymentItem::class, 'vendor_payment_id', 'id')->with('vendorBill');
    }

    public function payingAccount()
    {
        return $this->belongsTo(Account::class, 'paying_account_id', 'id');
    }

    public function cheques()
    {
        return $this->hasMany(\App\Models\Finance\Cheque::class, 'payment_id')->where('cheque_type', 'vendor')->with('bank');
    }
}
