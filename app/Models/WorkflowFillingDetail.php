<?php

namespace App\Models;

use App\Models\Inventory\RawProduct;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowFillingDetail extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'workflow_id',
        'workflow_item_consumption_id',
        'packaging_item_id',
        'capacity_per_item',
        'items_used',
        'total_material_kg',
        'total_material_cost',
        'material_cost_per_item',
        'packaging_charge',
        'total_cost_per_item',
        'total_filling_cost',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'capacity_per_item' => 'decimal:4',
        'items_used' => 'integer',
        'total_material_kg' => 'decimal:4',
        'total_material_cost' => 'decimal:2',
        'material_cost_per_item' => 'decimal:2',
        'packaging_charge' => 'decimal:2',
        'total_cost_per_item' => 'decimal:2',
        'total_filling_cost' => 'decimal:2',
    ];

    /**
     * Get the workflow that this filling detail belongs to.
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get the workflow item consumption related to this filling.
     */
    public function workflowItemConsumption(): BelongsTo
    {
        return $this->belongsTo(WorkflowItemConsumption::class);
    }

    /**
     * Get the packaging item (raw product) used.
     */
    public function packagingItem(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class, 'packaging_item_id');
    }

    /**
     * Calculate total cost including material and packaging.
     */
    public function calculateTotalCost(): float
    {
        return ($this->material_cost_per_item + $this->packaging_charge) * $this->items_used;
    }

    /**
     * Get cost breakdown as array.
     */
    public function getCostBreakdown(): array
    {
        return [
            'material_kg' => (float) $this->total_material_kg,
            'material_cost' => (float) $this->total_material_cost,
            'packaging_items' => $this->items_used,
            'capacity_per_item' => (float) $this->capacity_per_item,
            'costs' => [
                'material_per_item' => (float) $this->material_cost_per_item,
                'packaging_per_item' => (float) $this->packaging_charge,
                'total_per_item' => (float) $this->total_cost_per_item,
                'total_filling_cost' => (float) $this->total_filling_cost,
            ],
        ];
    }
}
