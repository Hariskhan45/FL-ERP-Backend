<?php

namespace App\Traits;

use App\Models\User;

/**
 * Trait for models that track who created/updated them.
 * Auto-sets created_by and updated_by fields.
 *
 * Requirements:
 * - Table must have `created_by` and `updated_by` columns
 */
trait HasAuditFields
{
    public static function bootHasAuditFields()
    {
        // Auto-set created_by and updated_by on creating
        static::creating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            $userId = auth()->id();
            if (!$model->created_by) {
                $model->created_by = $userId;
            }
            if (!$model->updated_by) {
                $model->updated_by = $userId;
            }
        });

        // Auto-set updated_by on updating
        static::updating(function ($model) {
            if (!auth()->check()) {
                return;
            }
            $model->updated_by = auth()->id();
        });
    }

    /**
     * Get the user who created the record.
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated the record.
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
