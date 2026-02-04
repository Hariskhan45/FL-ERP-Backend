<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormulationVersion extends BaseModel
{
    protected $fillable = [
        'formulation_id',
        'version_number',
        'version_type',
        'is_current',
        'is_approved',
        'change_summary',
        'change_notes',
        'created_by',
        'approved_by',
        'approved_at',
        'company_id',
        'branch_id',
        'updated_by',
    ];

    protected $casts = [
        'is_current' => 'boolean',
        'is_approved' => 'boolean',
        'approved_at' => 'datetime',
    ];

    /**
     * Get the formulation that owns this version.
     */
    public function formulation(): BelongsTo
    {
        return $this->belongsTo(Formulation::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get all ingredients for this version.
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(VersionIngredient::class, 'version_id');
    }

    /**
     * Get the cost record for this version.
     */
    public function cost(): HasOne
    {
        return $this->hasOne(VersionCost::class, 'version_id');
    }

    /**
     * Get changes from this version to other versions.
     */
    public function changesFrom(): HasMany
    {
        return $this->hasMany(VersionChange::class, 'from_version_id');
    }

    /**
     * Get changes to this version from other versions.
     */
    public function changesTo(): HasMany
    {
        return $this->hasMany(VersionChange::class, 'to_version_id');
    }

    /**
     * Get the user who created this version.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who approved this version.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Scope to get only current versions.
     */
    public function scopeCurrent($query)
    {
        return $query->where('is_current', true);
    }

    /**
     * Scope to get only approved versions.
     */
    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /**
     * Scope to order by version number.
     */
    public function scopeOrderedByVersion($query)
    {
        return $query->orderBy('version_number', 'desc');
    }

    /**
     * Check if this version is the current one.
     */
    public function isCurrent(): bool
    {
        return $this->formulation->current_version_id === $this->id;
    }

    /**
     * Get the total cost of all ingredients in this version.
     */
    public function getTotalCost(): float
    {
        return $this->ingredients()->sum('line_cost') ?? 0;
    }
}