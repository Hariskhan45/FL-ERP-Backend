<?php

namespace App\Models\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PolicyAssignmentApproval extends Model directly (not BaseModel) because:
 * - This table doesn't have company_id/branch_id columns
 * - This table doesn't have created_by/updated_by columns
 * - This table doesn't have deleted_at column (no soft deletes)
 */
class PolicyAssignmentApproval extends Model
{
    protected $table = 'policy_assignment_approvals';
    protected $guarded = [];

    protected $casts = [
        'approved_at' => 'datetime'
    ];

    /**
     * Get the assignment.
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(UserPolicyAssignment::class, 'assignment_id');
    }

    /**
     * Get the user who requested approval.
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Get the approver user.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /**
     * Scope: Get pending approvals
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope: Get approved
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }
}
