<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VersionChange extends BaseModel
{
    protected $fillable = [
        'from_version_id',
        'to_version_id',
        'change_type',
        'material_id',
        'old_quantity',
        'new_quantity',
        'old_unit',
        'new_unit',
        'old_unit_cost',
        'new_unit_cost',
        'old_line_cost',
        'new_line_cost',
        'change_description',
    ];

    protected $casts = [
        'old_quantity' => 'decimal:4',
        'new_quantity' => 'decimal:4',
        'old_unit_cost' => 'decimal:4',
        'new_unit_cost' => 'decimal:4',
        'old_line_cost' => 'decimal:4',
        'new_line_cost' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    /**
     * The attributes that should be mutated to dates.
     */
    public $timestamps = false;

    /**
     * Get the from version.
     */
    public function fromVersion(): BelongsTo
    {
        return $this->belongsTo(FormulationVersion::class, 'from_version_id');
    }

    /**
     * Get the to version.
     */
    public function toVersion(): BelongsTo
    {
        return $this->belongsTo(FormulationVersion::class, 'to_version_id');
    }

    /**
     * Get the material/raw product that was changed.
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class, 'material_id');
    }

    /**
     * Get the raw product that was changed (alias for material).
     */
    public function rawProduct(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class, 'material_id');
    }

    /**
     * Calculate the quantity change.
     */
    public function getQuantityChangeAttribute(): ?float
    {
        if ($this->old_quantity !== null && $this->new_quantity !== null) {
            return $this->new_quantity - $this->old_quantity;
        }
        return null;
    }

    /**
     * Calculate the unit cost change.
     */
    public function getUnitCostChangeAttribute(): ?float
    {
        if ($this->old_unit_cost !== null && $this->new_unit_cost !== null) {
            return $this->new_unit_cost - $this->old_unit_cost;
        }
        return null;
    }

    /**
     * Calculate the line cost change.
     */
    public function getLineCostChangeAttribute(): ?float
    {
        if ($this->old_line_cost !== null && $this->new_line_cost !== null) {
            return $this->new_line_cost - $this->old_line_cost;
        }
        return null;
    }

    /**
     * Scope to filter by change type.
     */
    public function scopeByChangeType($query, string $changeType)
    {
        return $query->where('change_type', $changeType);
    }

    /**
     * Scope to filter by material.
     */
    public function scopeByMaterial($query, int $materialId)
    {
        return $query->where('material_id', $materialId);
    }
}