<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class VendorType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vendor Type created',
            'updated' => 'Vendor Type updated',
            'deleted' => 'Vendor Type deleted',
            'restored' => 'Vendor Type restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function vendors()
    {
        return $this->hasMany(Vendor::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
