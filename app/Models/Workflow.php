<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Workflow extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'source_id',
        'source_type',
        'pipeline_stage_id',
        'status',
        'assigned_to_id',
        'completed_by_id',
        'percentage_progress',
        'is_quality_checked_completed',
        'operator_note',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'percentage_progress' => 'integer',
        'is_quality_checked_completed' => 'boolean',
    ];

    /**
     * Get the source model (polymorphic relationship).
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the pipeline stage that this workflow belongs to.
     */
    public function pipelineStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class);
    }

    /**
     * Get the user assigned to this workflow.
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * Get the user who completed this workflow.
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }

    /**
     * Get the workflow item consumptions for this workflow.
     */
    public function itemConsumptions(): HasMany
    {
        return $this->hasMany(WorkflowItemConsumption::class);
    }

    /**
     * Get the filling details for this workflow (if it's a filling stage).
     */
    public function fillingDetails(): HasMany
    {
        return $this->hasMany(WorkflowFillingDetail::class);
    }

    /**
     * Valid status transitions.
     */
    public static function getValidStatusTransitions(): array
    {
        return [
            'pending' => ['in_progress', 'cancelled'],
            'in_progress' => ['completed', 'on_hold', 'cancelled'],
            'on_hold' => ['in_progress', 'cancelled'],
            'completed' => ['quality_check'],
            'quality_check' => ['approved', 'rejected'],
            'approved' => [], // Final state
            'rejected' => ['in_progress'], // Can restart
            'cancelled' => [], // Final state
        ];
    }

    /**
     * Check if status transition is valid.
     */
    public function canTransitionTo(string $newStatus): bool
    {
        $validTransitions = self::getValidStatusTransitions();
        $currentStatus = $this->status;

        return in_array($newStatus, $validTransitions[$currentStatus] ?? []);
    }

    /**
     * Check if workflow status can be reversed.
     */
    public function canReverseStatus(): bool
    {
        // Cannot reverse if quality check is completed
        if ($this->is_quality_checked_completed) {
            return false;
        }

        // Cannot reverse final states
        if (in_array($this->status, ['approved', 'cancelled'])) {
            return false;
        }

        // Can reverse if not completed or if rejected
        return in_array($this->status, ['pending', 'in_progress', 'on_hold', 'rejected']);
    }

    /**
     * Get the previous valid status for reversal.
     */
    public function getPreviousStatus(): ?string
    {
        return match ($this->status) {
            'in_progress' => 'pending',
            'on_hold' => 'in_progress',
            'completed' => 'in_progress',
            'quality_check' => 'completed',
            'rejected' => 'quality_check',
            default => null,
        };
    }

    /**
     * Validate status transition before saving.
     */
    protected static function boot()
    {
        parent::boot();

        // TODO: Temporarily commented out status transition validation
        // Uncomment when status transition rules need to be enforced again
        /*
        static::updating(function ($workflow) {
            if ($workflow->isDirty('status')) {
                $oldStatus = $workflow->getOriginal('status');
                $newStatus = $workflow->status;

                if ($oldStatus && !$workflow->canTransitionTo($newStatus)) {
                    throw new \InvalidArgumentException(
                        "Invalid status transition from '{$oldStatus}' to '{$newStatus}'"
                    );
                }
            }
        });
        */
    }

    /**
     * Scope for active workflows.
     */
    public function scopeActive($query)
    {
        return $query->whereNotIn('status', ['completed', 'approved', 'cancelled']);
    }

    /**
     * Scope for completed workflows.
     */
    public function scopeCompleted($query)
    {
        return $query->whereIn('status', ['completed', 'approved']);
    }

    /**
     * Check if workflow is in final state.
     */
    public function isFinalState(): bool
    {
        return in_array($this->status, ['approved', 'cancelled']);
    }
}
