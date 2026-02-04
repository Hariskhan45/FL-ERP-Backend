<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VersionCost extends BaseModel
{
    protected $fillable = [
        'formulation_id',
        'version_id',
        'material_cost',
        'labor_cost',
        'overhead_cost',
        'total_cost',
        'cost_per_unit',
        'cost_per_kg',
        'batch_size',
        'calculated_at',
        'currency',
        'company_id',
        'branch_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'material_cost' => 'decimal:4',
        'labor_cost' => 'decimal:4',
        'overhead_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
        'cost_per_unit' => 'decimal:4',
        'cost_per_kg' => 'decimal:4',
        'batch_size' => 'decimal:4',
        'calculated_at' => 'datetime',
    ];

    /**
     * Get the formulation that owns this cost record.
     */
    public function formulation(): BelongsTo
    {
        return $this->belongsTo(Formulation::class);
    }

    /**
     * Get the version that owns this cost record.
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulationVersion::class, 'version_id');
    }

    /**
     * Calculate total cost from individual components.
     */
    public function calculateTotalCost(): float
    {
        return $this->material_cost + $this->labor_cost + $this->overhead_cost;
    }

    /**
     * Update total cost based on component costs.
     */
    public function updateTotalCost(): void
    {
        $this->total_cost = $this->calculateTotalCost();
        $this->save();
    }

    /**
     * Calculate cost per unit based on batch size.
     */
    public function calculateCostPerUnit(): ?float
    {
        if ($this->batch_size > 0) {
            return $this->total_cost / $this->batch_size;
        }
        return null;
    }

    /**
     * Update cost per unit based on current total cost and batch size.
     */
    public function updateCostPerUnit(): void
    {
        $this->cost_per_unit = $this->calculateCostPerUnit();
        $this->save();
    }
}