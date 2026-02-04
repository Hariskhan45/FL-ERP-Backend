<?php

namespace App\Models\Purchase;

use App\Models\Admin\Attachment;
use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use App\Models\Finance\BankAccount;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Vendor extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $with = ['thumbnail', 'addresses', 'representatives', 'country', 'state', 'city', 'vendorType', 'bankAccounts'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor created',
            'updated' => 'Vendor updated',
            'deleted' => 'Vendor deleted',
            'restored' => 'Vendor restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id');
    }

    public function addresses()
    {
        return $this->hasMany(VendorAddress::class, 'vendor_id', 'id')->with('country', 'state', 'city');
    }

    public function representatives()
    {
        return $this->hasMany(VendorRepresentative::class, 'vendor_id', 'id')->with('thumbnail');
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function state()
    {
        return $this->belongsTo(State::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function vendorType()
    {
        return $this->belongsTo(VendorType::class);
    }

    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class, 'account_of_id', 'id')->where('account_of', 1)->with('bank', 'currency');
    }

    public function documents()
    {
        return $this->morphMany(Attachment::class, 'source');
    }
}
