<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductionStageConsumption extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'production_id',
        'stage_id',
        'pipeline_id',
        'material_id',
        'consumable_id',
        'consumable_type',
        'quantity',
        'unit',
        'is_formula_item',
        'is_consumed',
        'consumed_at',
        'consumed_from_type',
        'finished_good_batch_id',
        'finished_good_batch_number',
        'capacity',
        'quantity_items',
        'use_consumed_quantity',
        'capacity_per_item',
        'number_of_items',
        'cost_per_kg',
        'division_quantity',
    ];

    protected $casts = [
        'is_formula_item' => 'boolean',
        'is_consumed' => 'boolean',
        'consumed_at' => 'datetime',
        'quantity' => 'decimal:2',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production Stage Consumption created',
            'updated' => 'Production Stage Consumption updated',
            'deleted' => 'Production Stage Consumption deleted',
            'restored' => 'Production Stage Consumption restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the production that this consumption belongs to.
     */
    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }

    /**
     * Get the pipeline stage for this consumption.
     */
    public function stage()
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    /**
     * Get the pipeline for this consumption.
     */
    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class, 'pipeline_id');
    }

    /**
     * Get the consumable item (polymorphic - can be RawProduct or Formulation).
     */
    public function consumable()
    {
        return $this->morphTo();
    }

    /**
     * Get the material (raw product) for this consumption.
     * Supports both old material_id and new polymorphic relationship.
     */
    public function material()
    {
        // If using new polymorphic relationship
        if ($this->consumable_id && $this->consumable_type) {
            return $this->consumable();
        }
        
        // Fallback to old material_id relationship
        return $this->belongsTo(RawProduct::class, 'material_id')->withoutGlobalScopes();
    }

    /**
     * Get the raw material if consumable is a RawProduct.
     */
    public function rawMaterial()
    {
        return $this->morphTo('consumable')->where('consumable_type', RawProduct::class);
    }

    /**
     * Get the formulation if consumable is a Formulation.
     */
    public function formulation()
    {
        return $this->morphTo('consumable')->where('consumable_type', \App\Models\Manufacturing\Formulation::class);
    }

    /**
     * Scope to get only consumed items.
     */
    public function scopeConsumed($query)
    {
        return $query->where('is_consumed', true);
    }

    /**
     * Scope to get only pending/planned items.
     */
    public function scopePending($query)
    {
        return $query->where('is_consumed', false);
    }

    /**
     * Scope to filter by production.
     */
    public function scopeForProduction($query, $productionId)
    {
        return $query->where('production_id', $productionId);
    }

    /**
     * Scope to filter by stage.
     */
    public function scopeForStage($query, $stageId)
    {
        return $query->where('stage_id', $stageId);
    }

    /**
     * Get the finished good batch (production) that this material was consumed from.
     */
    public function finishedGoodBatch()
    {
        return $this->belongsTo(Production::class, 'finished_good_batch_id');
    }
}

