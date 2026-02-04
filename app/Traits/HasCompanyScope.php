<?php

namespace App\Traits;

use App\Models\User;

/**
 * Trait for models that belong to a company.
 * Adds company_id global scope and auto-sets company_id on create/update.
 *
 * Requirements:
 * - Table must have `company_id` column
 */
trait HasCompanyScope
{
    public static function bootHasCompanyScope()
    {
        // Add global scope to filter by company
        static::addGlobalScope('company', function ($query) {
            if (!auth()->check()) {
                return;
            }
            $user = auth()->user();
            $userRoles = $user->roles->pluck('name');
            if (!$userRoles->contains('Super Admin')) {
                $table = $query->getModel()->getTable();
                $query->where("{$table}.company_id", $user->company_id);
            }
        });

        // Auto-set company_id on creating
        static::creating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            if (!$model->company_id) {
                $model->company_id = auth()->user()->company_id;
            }
        });

        // Auto-set company_id on updating (if not already set)
        static::updating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            if (!$model->company_id) {
                $model->company_id = auth()->user()->company_id;
            }
        });
    }

    /**
     * Scope to filter by specific company.
     */
    public function scopeForCompany($query, $companyId)
    {
        return $query->where($this->getTable() . '.company_id', $companyId);
    }
}
