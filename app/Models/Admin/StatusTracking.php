<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StatusTracking extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $table = 'status_tracking';

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Status Tracking created',
            'updated' => 'Status Tracking updated',
            'deleted' => 'Status Tracking deleted',
            'restored' => 'Status Tracking restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function source()
    {
        return $this->morphTo();
    }
}
