<?php

namespace App\Models\Asset;

use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Vehicle extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Vehicle created',
            'updated' => 'Vehicle updated',
            'deleted' => 'Vehicle deleted',
            'restored' => 'Vehicle restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
