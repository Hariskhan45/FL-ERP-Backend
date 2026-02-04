<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Policy extends BaseModel
{
    protected $table = 'policies';

    /**
     * Get all permissions in this policy.
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'policy_permissions')
            ->withPivot('level', 'is_inherited')
            ->withTimestamps();
    }

    /**
     * Get all user assignments for this policy.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(UserPolicyAssignment::class);
    }

    /**
     * Get active assignments for this policy.
     */
    public function activeAssignments(): HasMany
    {
        return $this->hasMany(UserPolicyAssignment::class)
            ->where('is_active', true)
            ->where('status', 'active');
    }

    /**
     * Get all users assigned to this policy.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_policy_assignments')
            ->withPivot('is_active', 'status', 'assigned_at', 'expires_at', 'assigned_by')
            ->withTimestamps();
    }

    /**
     * Get active users assigned to this policy.
     */
    public function activeUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_policy_assignments')
            ->wherePivot('is_active', true)
            ->wherePivot('status', 'active')
            ->where(function ($query) {
                $query->whereNull('user_policy_assignments.expires_at')
                    ->orWhere('user_policy_assignments.expires_at', '>', now());
            })
            ->withPivot('is_active', 'status', 'assigned_at', 'expires_at')
            ->withTimestamps();
    }

    /**
     * Scope: Get only active policies
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope: Get only default policies
     */
    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Scope: Get non-system policies (user-created)
     */
    public function scopeNonSystem($query)
    {
        return $query->where('is_system', false);
    }

    /**
     * Scope: Get by company
     */
    public function scopeByCompany($query, $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Get message for activity log
     */
    protected function getActivityMessage($event)
    {
        return "{$event} policy: {$this->name}";
    }

    /**
     * Check if a user has this policy assigned.
     */
    public function isAssignedToUser(int $userId): bool
    {
        return $this->activeAssignments()
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * Check if policy has a specific permission.
     */
    public function hasPermission(string $permissionName): bool
    {
        return $this->permissions()
            ->where('name', $permissionName)
            ->exists();
    }

    /**
     * Get permission level for a specific permission.
     */
    public function getPermissionLevel(string $permissionName): ?string
    {
        $permission = $this->permissions()
            ->where('name', $permissionName)
            ->first();

        return $permission?->pivot?->level;
    }

    /**
     * Get assignment stats.
     */
    public function getAssignmentStats(): array
    {
        return [
            'total' => $this->assignments()->count(),
            'active' => $this->assignments()->where('status', 'active')->count(),
            'expired' => $this->assignments()->where('status', 'expired')->count(),
            'pending' => $this->assignments()->where('status', 'pending')->count(),
            'revoked' => $this->assignments()->where('status', 'revoked')->count(),
            'expiring_soon' => $this->assignments()
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->where('expires_at', '<=', now()->addDays(7))
                ->count()
        ];
    }
}
