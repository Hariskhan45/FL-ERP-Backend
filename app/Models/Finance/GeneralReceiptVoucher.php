<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GeneralReceiptVoucher extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'General Receipt Voucher created',
            'updated' => 'General Receipt Voucher updated',
            'deleted' => 'General Receipt Voucher deleted',
            'restored' => 'General Receipt Voucher restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function paymentItems()
    {
        return $this->hasMany(GeneralPaymentVoucherItem::class);
    }

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'payment_id');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function transactions()
    {
        return $this->morphMany(AccountTransaction::class, 'source');
    }

    public function receivingAccount()
    {
        return $this->belongsTo(Account::class, 'receiving_account_id');
    }
}
