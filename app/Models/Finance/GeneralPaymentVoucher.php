<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GeneralPaymentVoucher extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'General Payment Voucher created',
            'updated' => 'General Payment Voucher updated',
            'deleted' => 'General Payment Voucher deleted',
            'restored' => 'General Payment Voucher restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function paymentItems()
    {
        return $this->hasMany(GeneralPaymentVoucherItem::class);
    }

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'payment_id')->with('bank');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function payingAccount()
    {
        return $this->belongsTo(Account::class, 'paying_account_id');
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function transactions()
    {
        return $this->morphMany(AccountTransaction::class, 'source');
    }
}
