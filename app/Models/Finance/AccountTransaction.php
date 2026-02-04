<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\SaleInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AccountTransaction extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['deletedBy'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Account Transaction created',
            'updated' => 'Account Transaction updated',
            'deleted' => 'Account Transaction deleted',
            'restored' => 'Account Transaction restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function account()
    {
        return $this->belongsTo(Account::class, 'account_id', 'id');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by', 'id')->with('employee');
    }

    public function source()
    {
        return $this->morphTo();
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'source_id', 'id')->where('transaction_through', 'sale_invoice');
    }

    public function customerPayment()
    {
        return $this->belongsTo(CustomerPayment::class, 'source_id', 'id')->where('transaction_through', 'customer_payment');
    }

    public function generalPaymentVoucher()
    {
        return $this->belongsTo(GeneralPaymentVoucher::class, 'source_id', 'id')->where('transaction_through', 'general_payment_voucher');
    }

    public function generalReceiptVoucher()
    {
        return $this->belongsTo(GeneralReceiptVoucher::class, 'source_id', 'id')->where('transaction_through', 'general_receipt_voucher');
    }

    public function production()
    {
        return $this->belongsTo(\App\Models\Manufacturing\Production::class, 'source_id', 'id')->where('transaction_through', 'production');
    }

}
