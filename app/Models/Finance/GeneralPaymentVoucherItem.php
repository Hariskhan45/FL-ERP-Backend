<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GeneralPaymentVoucherItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['expanseAccount'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'General Payment Voucher Item created',
            'updated' => 'General Payment Voucher Item updated',
            'deleted' => 'General Payment Voucher Item deleted',
            'restored' => 'General Payment Voucher Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function generalPaymentVoucher()
    {
        return $this->belongsTo(GeneralPaymentVoucher::class);
    }

    public function expanseAccount()
    {
        return $this->belongsTo(Account::class, 'expanse_account_id');
    }
}
