<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;

class EmployeeLeave extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Leave created',
            'updated' => 'Employee Leave updated',
            'deleted' => 'Employee Leave deleted',
            'restored' => 'Employee Leave restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the employee that owns the leave.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the leave type that owns the leave.
     */
    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }
}
