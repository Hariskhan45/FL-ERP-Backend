<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PayrollRecord extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'payroll_period_id',
        'user_id',
        'company_id',
        'branch_id',
        'department_id',
        'designation_id',
        'total_earnings',
        'total_deductions',
        'net_salary',
        'status',
        'is_bulk_generated',
        'created_by',
        'updated_by'
    ];

    protected $casts = [
        'total_earnings' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'status' => 'string',
        'is_bulk_generated' => 'boolean',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Payroll Record created',
            'updated' => 'Payroll Record updated',
            'deleted' => 'Payroll Record deleted',
            'restored' => 'Payroll Record restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payrollPeriod()
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    
    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for active payrolls (not cancelled)
     */
    public function scopeActive($query)
    {
        return $query->where('status', '!=', 'cancelled');
    }

    /**
     * Check if payroll can be edited
     */
    public function canBeEdited(): bool
    {
        // Bulk generated payrolls cannot be edited
        if ($this->is_bulk_generated) {
            return false;
        }
        
        return in_array($this->status, ['draft', 'approved']);
    }

    /**
     * Check if payroll can be processed
     */
    public function canBeProcessed(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Check if payroll can be paid
     */
    public function canBePaid(): bool
    {
        return $this->status === 'processed';
    }

    /**
     * Check if payroll can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return !in_array($this->status, ['paid', 'cancelled']);
    }

    /**
     * Get status display text
     */
    public function getStatusDisplayAttribute(): string
    {
        return match($this->status) {
            'draft' => 'Draft',
            'approved' => 'Approved',
            'processed' => 'Processed',
            'paid' => 'Paid',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->status)
        };
    }
}
