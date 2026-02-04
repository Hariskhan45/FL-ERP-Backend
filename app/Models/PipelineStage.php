<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineStage extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'order',
        'pipeline_id',
        'probability',
        'default_follow_up_days',
        'is_follow_up_required',
        'max_days_in_stage',
        'hours',
        'minutes',
        'is_produced_good_stage',
        'is_final_stage',
        'is_filling_stage'
    ];

    protected $casts = [
        'is_follow_up_required' => 'boolean',
        'is_produced_good_stage' => 'boolean',
        'is_final_stage' => 'boolean',
        'is_filling_stage' => 'boolean',
        'probability' => 'decimal:2',
    ];

    /**
     * The model's default values for attributes.
     * Ensures stage type flags default to false if not set.
     *
     * @var array
     */
    protected $attributes = [
        'is_produced_good_stage' => false,
        'is_filling_stage' => false,
        'is_final_stage' => false,
    ];

    /**
     * Get the pipeline that owns the stage.
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }
}
