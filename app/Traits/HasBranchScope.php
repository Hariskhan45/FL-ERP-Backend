<?php

namespace App\Traits;

/**
 * Trait for models that belong to a branch.
 * Adds branch_id global scope and auto-sets branch_id on create/update.
 *
 * Requirements:
 * - Table must have `branch_id` column
 */
trait HasBranchScope
{
    public static function bootHasBranchScope()
    {
        // Add global scope to filter by branch
        static::addGlobalScope('branch', function ($query) {
            if (!auth()->check()) {
                return;
            }
            $user = auth()->user();
            $userRoles = $user->roles->pluck('name');
            if (!$userRoles->contains('Super Admin')) {
                // Check if branch context was overridden via middleware (X-Branch-Id header)
                $activeBranchId = request()->attributes->get('active_branch_id');

                if ($activeBranchId === 0) {
                    // "All Branches" - skip branch filter entirely
                    // HasCompanyScope still applies for security
                    return;
                }

                $table = $query->getModel()->getTable();
                $branchId = $activeBranchId !== null ? $activeBranchId : $user->branch_id;

                $query->where(function ($query) use ($table, $branchId) {
                    $query->where("{$table}.branch_id", $branchId)
                        ->orWhere("{$table}.branch_id", 0)
                        ->orWhereNull("{$table}.branch_id");
                });
            }
        });

        // Auto-set branch_id on creating
        static::creating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            if (!isset($model->branch_id)) {
                $model->branch_id = request()->has('branch_id')
                    ? request('branch_id')
                    : (auth()->user()->branch_id ?? 0);
            }
        });

        // Auto-set branch_id on updating (if not already set)
        static::updating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            if (!isset($model->branch_id)) {
                $model->branch_id = request()->has('branch_id')
                    ? request('branch_id')
                    : (auth()->user()->branch_id ?? 0);
            }
        });
    }

    /**
     * Scope to filter by specific branch.
     */
    public function scopeForBranch($query, $branchId)
    {
        return $query->where($this->getTable() . '.branch_id', $branchId);
    }
}
