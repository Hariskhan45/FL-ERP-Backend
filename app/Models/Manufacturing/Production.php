<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\FormulationVersion;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\ProductionFilling;
use App\Models\Manufacturing\ProductionItem;
use App\Models\Manufacturing\ProductionQuantityDetail;
use App\Models\Manufacturing\ProductionStageConsumption;
use App\Models\Manufacturing\WasteProduction;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\StockTransaction;
use App\Models\Workflow;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Production extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'formula_id',
        'version_id',
        'pipeline_id',
        'status',
        'current_stage_id',
        'batch_size',
        'no_of_quantity',
        'priority',
        'scheduled_date',
        'initiated_by',
        'notes',
        'use_consumed_quantity_calculation',
        'remaining_quantity',
        // Reserve tracking fields
        'is_stock_reserved',
        'stock_reserved_at',
        'produced_goods_completed_at',
        'filling_completed_at',
        'show_in_finished_goods',
        // Adjusted batch size fields (Step 9)
        'adjusted_batch_size',
        'previous_batch_id',
        'previous_batch_remaining_used',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_stock_reserved' => 'boolean',
        'show_in_finished_goods' => 'boolean',
        'stock_reserved_at' => 'datetime',
        'produced_goods_completed_at' => 'datetime',
        'filling_completed_at' => 'datetime',
        'scheduled_date' => 'date',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production created',
            'updated' => 'Production updated',
            'deleted' => 'Production deleted',
            'restored' => 'Production restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function productionItems()
    {
        return $this->hasMany(ProductionItem::class, 'production_id');
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class, 'product_assembly_id')->with('colorCode', 'category');
    }

    public function formulation()
    {
        return $this->belongsTo(Formulation::class, 'formula_id');
    }

    public function formulationVersion()
    {
        return $this->belongsTo(FormulationVersion::class, 'version_id');
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class, 'pipeline_id');
    }

    public function currentStage()
    {
        return $this->belongsTo(PipelineStage::class, 'current_stage_id');
    }

    public function scopePending($query)
    {
        return $query->where('is_active', 1);
    }

    public function scopeCompleted($query)
    {
        return $query->where('is_active', 0);
    }

    public function filling()
    {
        return $this->belongsToMany(Filling::class, 'production_fillings', 'production_id', 'filling_id')
                    ->withTimestamps();
    }

    public function wastage()
    {
        return $this->hasMany(WasteProduction::class, 'production_id');
    }

    public function productionQuantityDetails()
    {
        return $this->hasMany(ProductionQuantityDetail::class, 'production_id');
    }

    /**
     * Get the stage consumptions for this production.
     */
    public function stageConsumptions()
    {
        return $this->hasMany(ProductionStageConsumption::class, 'production_id');
    }

    /**
     * Get the production reserves for this production.
     */
    public function reserves()
    {
        return $this->hasMany(ProductionReserve::class, 'production_id');
    }

    /**
     * Get the previous batch production (for adjusted batch size calculation).
     */
    public function previousBatch()
    {
        return $this->belongsTo(Production::class, 'previous_batch_id');
    }

    /**
     * Get productions that used this batch as previous batch.
     */
    public function subsequentBatches()
    {
        return $this->hasMany(Production::class, 'previous_batch_id');
    }

    /**
     * Get the adjusted batch size (original + previous remaining).
     * If adjusted_batch_size is not set, calculate it dynamically.
     */
    public function getAdjustedBatchSizeAttribute()
    {
        // If already calculated and stored, return it
        if ($this->attributes['adjusted_batch_size'] ?? null) {
            return (float) $this->attributes['adjusted_batch_size'];
        }

        // Otherwise, calculate dynamically
        return $this->calculateAdjustedBatchSize();
    }

    /**
     * Calculate adjusted batch size including previous batch remaining.
     * 
     * @return float
     */
    public function calculateAdjustedBatchSize(): float
    {
        $originalBatchSize = (float) ($this->batch_size ?? $this->no_of_quantity ?? 0);
        $previousRemaining = $this->getPreviousBatchRemaining();
        
        return $originalBatchSize + $previousRemaining;
    }

    /**
     * Get remaining quantity from previous batch of same formula.
     * 
     * @return float
     */
    public function getPreviousBatchRemaining(): float
    {
        // If we have a specific previous batch linked
        if ($this->previous_batch_id) {
            $previousBatch = Production::find($this->previous_batch_id);
            if ($previousBatch) {
                return (float) ($previousBatch->remaining_quantity ?? 0);
            }
        }

        // Auto-find previous batch for same formula
        $previousBatch = Production::where('formula_id', $this->formula_id)
            ->where('id', '!=', $this->id)
            ->where('remaining_quantity', '>', 0)
            ->whereIn('status', ['completed', 'partial'])
            ->orderBy('created_at', 'desc')
            ->first();

        return $previousBatch ? (float) $previousBatch->remaining_quantity : 0;
    }

    /**
     * Get the workflows for this production (polymorphic relationship).
     */
    public function workflows()
    {
        return $this->morphMany(Workflow::class, 'source');
    }

    /**
     * Get the stock transactions for this production.
     */
    public function stockTransactions()
    {
        return $this->hasMany(StockTransaction::class);
    }

    /**
     * Get the account transactions for this production.
     */
    public function accountTransactions()
    {
        return $this->morphMany(\App\Models\Finance\AccountTransaction::class, 'source');
    }

    /**
     * Get the current workflow status.
     */
    public function getCurrentWorkflowStatus()
    {
        return $this->workflows()
                    ->where('pipeline_stage_id', $this->current_stage_id)
                    ->latest()
                    ->first();
    }

    /**
     * Check if the production status can be reversed.
     */
    public function canReverseStatus()
    {
        $currentWorkflow = $this->getCurrentWorkflowStatus();
        
        if (!$currentWorkflow) {
            return false;
        }

        // Can reverse if workflow is not completed and not quality checked
        return $currentWorkflow->status !== 'completed' && 
               !$currentWorkflow->is_quality_checked_completed;
    }

    /**
     * Get all workflows ordered by stage progression.
     */
    public function getWorkflowHistory()
    {
        return $this->workflows()
                    ->with(['pipelineStage', 'assignedTo', 'completedBy'])
                    ->orderBy('created_at')
                    ->get();
    }

    /**
     * Check if production is at a specific stage.
     */
    public function isAtStage($stageId)
    {
        return $this->current_stage_id == $stageId;
    }

    /**
     * Get the progress percentage for current stage.
     */
    public function getCurrentStageProgress()
    {
        $currentWorkflow = $this->getCurrentWorkflowStatus();
        return $currentWorkflow ? $currentWorkflow->percentage_progress : 0;
    }
}
