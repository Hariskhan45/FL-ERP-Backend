<?php

namespace App\Models\Purchase;

use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorAddress extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Address created',
            'updated' => 'Vendor Address updated',
            'deleted' => 'Vendor Address deleted',
            'restored' => 'Vendor Address restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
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

    public function scopeShipping($query)
    {
        return $query->where('address_type', 1);
    }

    public function scopeBilling($query)
    {
        return $query->where('address_type', 2);
    }

    public function scopeOther($query)
    {
        return $query->where('address_type', 3);
    }

    protected $appends = ['address_type_name'];

    public function getAddressTypeNameAttribute()
    {
        $addressType = [
            1 => 'Shipping',
            2 => 'Billing',
            3 => 'Other'
        ];

        return $addressType[$this->address_type];
    }
}
