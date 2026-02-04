<?php

namespace App\Models\General;

use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use App\Models\Purchase\Vendor;
use App\Models\Sale\Customer;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ContactPerson extends BaseModel
{
    use HasFactory;

    protected $table = 'contact_persons';
    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Contact Person created',
            'updated' => 'Contact Person updated',
            'deleted' => 'Contact Person deleted',
            'restored' => 'Contact Person restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id');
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
}
