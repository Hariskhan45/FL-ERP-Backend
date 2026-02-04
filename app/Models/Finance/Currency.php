<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Currency extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Currency created',
            'updated' => 'Currency updated',
            'deleted' => 'Currency deleted',
            'restored' => 'Currency restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
