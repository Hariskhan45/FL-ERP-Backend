<?php

namespace App\Models\Purchase;

use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorRepresentative extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Representative created',
            'updated' => 'Vendor Representative updated',
            'deleted' => 'Vendor Representative deleted',
            'restored' => 'Vendor Representative restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id');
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
}
