<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineStageTransition extends Model
{
    use HasFactory;

    protected $fillable = [
        'pipeline_id',
        'from_stage_id',
        'to_stage_id',
        'is_allowed'
    ];

    protected $casts = [
        'is_allowed' => 'boolean',
    ];

    /**
     * Get the pipeline that owns the transition.
     */
    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    /**
     * Get the from stage.
     */
    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'from_stage_id');
    }

    /**
     * Get the to stage.
     */
    public function toStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'to_stage_id');
    }
}
