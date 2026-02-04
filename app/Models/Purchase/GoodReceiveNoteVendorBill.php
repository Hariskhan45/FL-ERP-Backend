<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GoodReceiveNoteVendorBill extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Good Receive Note Vendor Bill created',
            'updated' => 'Good Receive Note Vendor Bill updated',
            'deleted' => 'Good Receive Note Vendor Bill deleted',
            'restored' => 'Good Receive Note Vendor Bill restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function goodReceiveNote()
    {
        return $this->belongsTo(GoodReceiveNote::class);
    }

    public function vendorBill()
    {
        return $this->belongsTo(VendorBill::class);
    }
}
