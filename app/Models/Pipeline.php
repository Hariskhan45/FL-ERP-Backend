<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pipeline extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'model',
        'description',
        'is_default',
        'status'
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    /**
     * Get the stages for the pipeline.
     * Explicitly selects stage type flags to ensure they're included in API responses.
     */
    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class)
            ->select([
                'id',
                'pipeline_id',
                'name',
                'order',
                'probability',
                'is_produced_good_stage',
                'is_filling_stage',
                'is_final_stage',
                'default_follow_up_days',
                'is_follow_up_required',
                'max_days_in_stage',
                'hours',
                'minutes',
            ])
            ->orderBy('order');
    }

    /**
     * Get the stage transitions for the pipeline.
     */
    public function stageTransitions(): HasMany
    {
        return $this->hasMany(PipelineStageTransition::class);
    }

    /**
     * Scope a query to only include active pipelines.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope a query to filter by model type.
     */
    public function scopeByModel($query, $model)
    {
        return $query->where('model', $model);
    }
}
