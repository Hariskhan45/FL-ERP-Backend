<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GoodReceiveNote extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Good Receive Note created',
            'updated' => 'Good Receive Note updated',
            'deleted' => 'Good Receive Note deleted',
            'restored' => 'Good Receive Note restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by_id', 'id')->with(['employee']);
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by_id', 'id')->with(['employee']);
    }

    public function rawProducts()
    {
        return $this->hasMany(GoodReceiveNoteItem::class, 'good_receive_note_id', 'id');
    }

    public function serviceItems()
    {
        return $this->hasMany(GoodReceiveNoteService::class, 'good_receive_note_id', 'id')->with(['createdBy', 'updatedBy', 'taxCategory', 'asset']);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->with(['employee']);
    }

    public function linkedLocalPurchaseOrders()
    {
        return $this->hasMany(LpoGrn::class, 'good_receive_note_id', 'id');
    }
    

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'id');
    }

    public function goodReceiveNoteVendorBill()
    {
        return $this->hasOne(GoodReceiveNoteVendorBill::class, 'good_receive_note_id', 'id');
    }

    public function convertedVendorBill()
    {
        return $this->belongsTo(VendorBill::class, 'converted_bill_id', 'id');
    }
}
