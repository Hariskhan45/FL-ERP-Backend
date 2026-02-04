<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LeaveType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Leave Type created',
            'updated' => 'Leave Type updated',
            'deleted' => 'Leave Type deleted',
            'restored' => 'Leave Type restored',
            default => parent::getActivityMessage($event),
        };
    }
}
