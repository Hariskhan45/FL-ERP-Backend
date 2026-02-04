<?php

namespace App\Models;

use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Production;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemConsumed extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'item_consumed';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'production_id',
        'workflow_id',
        'material_id',
        'stage_id',
        'consumed_by',
        'consumed_quantity',
        'unit',
        'is_formula_item',
        'consumed_at',
        'notes',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'consumed_quantity' => 'decimal:4',
        'is_formula_item' => 'boolean',
        'consumed_at' => 'datetime',
    ];

    /**
     * Get the production that this consumption belongs to.
     */
    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    /**
     * Get the workflow that this consumption belongs to.
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get the material that was consumed.
     * For formula items, this returns the Formulation.
     * For raw materials, this returns the RawProduct.
     */
    public function material()
    {
        if ($this->is_formula_item) {
            return $this->belongsTo(\App\Models\Manufacturing\Formulation::class, 'material_id')->withoutGlobalScopes();
        }
        
        return $this->belongsTo(RawProduct::class, 'material_id')->withoutGlobalScopes();
    }

    /**
     * Get the stage where the consumption occurred.
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    /**
     * Get the user who consumed the material.
     */
    public function consumedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consumed_by');
    }

    /**
     * Scope for formula items.
     */
    public function scopeFormulaItems($query)
    {
        return $query->where('is_formula_item', true);
    }

    /**
     * Scope for extra items.
     */
    public function scopeExtraItems($query)
    {
        return $query->where('is_formula_item', false);
    }

    /**
     * Scope for consumption by date range.
     */
    public function scopeByDateRange($query, $dateFrom, $dateTo)
    {
        return $query->whereBetween('consumed_at', [$dateFrom, $dateTo]);
    }

    /**
     * Scope for consumption by stage.
     */
    public function scopeByStage($query, $stageId)
    {
        return $query->where('stage_id', $stageId);
    }

    /**
     * Scope for consumption by material.
     */
    public function scopeByMaterial($query, $materialId)
    {
        return $query->where('material_id', $materialId);
    }
}
