<?php

namespace App\Models\HRM;

use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use App\Models\Purchase\Vendor;
use App\Models\Sale\Customer;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Address extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $appends = ['address_type_name'];
    protected $with = ['country', 'state', 'city', 'relatedTo'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Address created',
            'updated' => 'Address updated',
            'deleted' => 'Address deleted',
            'restored' => 'Address restored',
            default => parent::getActivityMessage($event),
        };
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

    public function relatedTo()
    {
        if ($this->relation_type == 1) {
            return $this->belongsTo(Vendor::class, 'relation_id');
        } else {
            return $this->belongsTo(Customer::class, 'relation_id');
        }
    }

    public function getAddressTypeNameAttribute()
    {
        $addressType = [
            1 => 'Shipping',
            2 => 'Billing',
            3 => 'Both',
            4 => 'Other'
        ];

        return $addressType[$this->address_type];
    }
}
