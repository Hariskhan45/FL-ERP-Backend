<?php

namespace App\Models\Finance;

use App\Models\Admin\Attachment;
use App\Models\Admin\StatusTracking;
use App\Models\BaseModel;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPayment;
use App\Models\Sale\CustomerPayment;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Cheque extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['bank', 'source', 'attachments', 'paymentThrough'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Cheque created',
            'updated' => 'Cheque updated',
            'deleted' => 'Cheque deleted',
            'restored' => 'Cheque restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendorBill()
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function source()
    {
        return $this->morphTo();
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function paymentThrough()
    {
        if ($this->cheque_type == 'vendor') {
            return $this->belongsTo(VendorPayment::class, 'payment_id');
        } else {
            return $this->belongsTo(CustomerPayment::class, 'payment_id');
        }
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'source');
    }

    public function statusTracking()
    {
        return $this->morphMany(StatusTracking::class, 'source');
    }
}
