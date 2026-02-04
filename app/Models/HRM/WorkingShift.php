<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class WorkingShift extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Working Shift created',
            'updated' => 'Working Shift updated',
            'deleted' => 'Working Shift deleted',
            'restored' => 'Working Shift restored',
            default => parent::getActivityMessage($event),
        };
    }
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
