<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $table = 'permissions';
    protected $guarded = [];
    protected $with = [];

    /**
     * Get all policies that have this permission.
     */
    public function policies(): BelongsToMany
    {
        return $this->belongsToMany(Policy::class, 'policy_permissions')
            ->withPivot('level', 'is_inherited')
            ->withTimestamps();
    }

    /**
     * Scope: Get permissions by module
     */
    public function scopeByModule($query, string $module)
    {
        return $query->where('module', $module);
    }

    /**
     * Scope: Get permissions by entity
     */
    public function scopeByEntity($query, string $entity)
    {
        return $query->where('entity', $entity);
    }

    /**
     * Scope: Get high-risk permissions
     */
    public function scopeHighRisk($query)
    {
        return $query->where('risk_level', 'high');
    }

    /**
     * Scope: Get active permissions
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get full permission name: module.entity.functionality
     */
    public function getFullNameAttribute(): string
    {
        return "{$this->module}.{$this->entity}.{$this->functionality}";
    }
}
