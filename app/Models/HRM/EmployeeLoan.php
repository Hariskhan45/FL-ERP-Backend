<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeLoan extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['user'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Loan created',
            'updated' => 'Employee Loan updated',
            'deleted' => 'Employee Loan deleted',
            'restored' => 'Employee Loan restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
