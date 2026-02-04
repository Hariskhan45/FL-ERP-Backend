<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GeneralReceiptVoucherItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'General Receipt Voucher Item created',
            'updated' => 'General Receipt Voucher Item updated',
            'deleted' => 'General Receipt Voucher Item deleted',
            'restored' => 'General Receipt Voucher Item restored',
            default => parent::getActivityMessage($event),
        };
    }
}
