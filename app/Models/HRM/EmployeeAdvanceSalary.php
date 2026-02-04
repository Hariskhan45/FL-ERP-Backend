<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeAdvanceSalary extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $appends = ['salary', 'months'];

    protected $casts = [
        'status' => 'string',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Advance Salary created',
            'updated' => 'Employee Advance Salary updated',
            'deleted' => 'Employee Advance Salary deleted',
            'restored' => 'Employee Advance Salary restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for pending advance salaries
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for approved advance salaries
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for cancelled advance salaries
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'rejected');
    }

    /**
     * Check if advance salary is pending
     */
    public function isPending()
    {
        return $this->status === 'pending';
    }

    /**
     * Check if advance salary is approved
     */
    public function isApproved()
    {
        return $this->status === 'approved';
    }

    /**
     * Check if advance salary is cancelled
     */
    public function isCancelled()
    {
        return $this->status === 'rejected';
    }

    /**
     * Check if advance salary can be approved
     */
    public function canBeApproved()
    {
        return $this->status === 'pending';
    }

    /**
     * Check if advance salary can be cancelled
     */
    public function canBeCancelled()
    {
        return in_array($this->status, ['pending', 'approved']);
    }

    /**
     * Get status display attribute
     */
    public function getStatusDisplayAttribute()
    {
        return match ($this->status) {
            'pending' => 'Pending',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            default => ucfirst($this->status),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function salaryAdvanceItems()
    {
        return $this->hasMany(EmployeeAdvanceSalaryDetails::class, 'employee_advance_salary_id', 'id');
    }

    public function getSalaryAttribute()
    {
        return $this->salaryAdvanceItems->sum('amount');
    }

    public function getMonthsAttribute()
    {
        return $this->salaryAdvanceItems->map(function ($item) {
            return $item->year . '-' . str_pad($item->month, 2, '0', STR_PAD_LEFT);
        })->implode(', ');
    }
}
