<?php

namespace App\Models\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * UserPolicyAssignment extends Model directly (not BaseModel) because:
 * - This table doesn't have company_id/branch_id columns
 * - Company/branch filtering is done through the related Policy model
 */
class UserPolicyAssignment extends Model
{
    use SoftDeletes;

    protected $table = 'user_policy_assignments';
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'assigned_at' => 'datetime',
        'expires_at' => 'datetime',
        'expired_at' => 'datetime',
        'last_renewed_at' => 'datetime',
        'renewal_requested_at' => 'datetime'
    ];

    /**
     * Get the assigned user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the policy.
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    /**
     * Get the user who made the assignment.
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * Get the supervisor.
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /**
     * Get approval records for this assignment.
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(PolicyAssignmentApproval::class, 'assignment_id');
    }

    /**
     * Check if assignment is expired
     */
    public function isExpired(): bool
    {
        if ($this->expires_at === null) {
            return false;
        }
        return now() > $this->expires_at;
    }

    /**
     * Check if assignment is expiring soon (within 7 days)
     */
    public function isExpiringSoon(): bool
    {
        if ($this->expires_at === null) {
            return false;
        }
        $daysUntilExpiry = now()->diffInDays($this->expires_at);
        return $daysUntilExpiry <= 7 && $daysUntilExpiry > 0;
    }

    /**
     * Get days remaining until expiry
     */
    public function getDaysRemaining(): ?int
    {
        if ($this->expires_at === null) {
            return null;
        }
        return now()->diffInDays($this->expires_at, false);
    }

    /**
     * Scope: Get only active assignments
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active')->where('is_active', true);
    }

    /**
     * Scope: Get only expired assignments
     */
    public function scopeExpired($query)
    {
        return $query->where('status', 'expired')->orWhere('expires_at', '<', now());
    }

    /**
     * Scope: Get expiring soon (within 7 days)
     */
    public function scopeExpiringSoon($query)
    {
        return $query->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays(7))
            ->where('is_active', true);
    }

    /**
     * Scope: Get by user
     */
    public function scopeByUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope: Get by policy
     */
    public function scopeByPolicy($query, $policyId)
    {
        return $query->where('policy_id', $policyId);
    }

}
