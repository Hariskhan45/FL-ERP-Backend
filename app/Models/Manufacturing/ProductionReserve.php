<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\Inventory\RawProduct;
use App\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionReserve extends BaseModel
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'production_reserves';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'production_id',
        'formula_id',
        'formula_version_id',
        'pipeline_stage_id',
        'raw_product_id',
        'reserved_quantity',
        'reserved_unit',
        'consumed_quantity',
        'status',
        'reserved_at',
        'consumed_at',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'reserved_quantity' => 'decimal:3',
        'consumed_quantity' => 'decimal:3',
        'reserved_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /**
     * Valid status values for the reserve.
     */
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_PARTIALLY_CONSUMED = 'partially_consumed';
    public const STATUS_FULLY_CONSUMED = 'fully_consumed';
    public const STATUS_RELEASED = 'released';

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production Reserve created',
            'updated' => 'Production Reserve updated',
            'deleted' => 'Production Reserve deleted',
            'restored' => 'Production Reserve restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the production that owns this reserve.
     */
    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class, 'production_id');
    }

    /**
     * Get the formula associated with this reserve.
     */
    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formulation::class, 'formula_id');
    }

    /**
     * Get the formula version associated with this reserve.
     */
    public function formulaVersion(): BelongsTo
    {
        return $this->belongsTo(FormulationVersion::class, 'formula_version_id');
    }

    /**
     * Get the raw product (material) that is reserved.
     */
    public function rawProduct(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    /**
     * Get the pipeline stage at which this reserve was created.
     */
    public function pipelineStage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    /**
     * Scope to get only reserved items.
     */
    public function scopeReserved($query)
    {
        return $query->where('status', self::STATUS_RESERVED);
    }

    /**
     * Scope to get partially consumed items.
     */
    public function scopePartiallyConsumed($query)
    {
        return $query->where('status', self::STATUS_PARTIALLY_CONSUMED);
    }

    /**
     * Scope to get fully consumed items.
     */
    public function scopeFullyConsumed($query)
    {
        return $query->where('status', self::STATUS_FULLY_CONSUMED);
    }

    /**
     * Scope to get released items.
     */
    public function scopeReleased($query)
    {
        return $query->where('status', self::STATUS_RELEASED);
    }

    /**
     * Scope to get active (not released) reserves.
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [
            self::STATUS_RESERVED,
            self::STATUS_PARTIALLY_CONSUMED,
        ]);
    }

    /**
     * Get the remaining quantity that can still be consumed.
     */
    public function getRemainingQuantityAttribute(): float
    {
        return max(0, $this->reserved_quantity - $this->consumed_quantity);
    }

    /**
     * Check if this reserve is fully consumed.
     */
    public function isFullyConsumed(): bool
    {
        return $this->consumed_quantity >= $this->reserved_quantity;
    }

    /**
     * Check if this reserve has any consumption.
     */
    public function hasConsumption(): bool
    {
        return $this->consumed_quantity > 0;
    }

    /**
     * Update the status based on consumption.
     */
    public function updateStatusBasedOnConsumption(): void
    {
        if ($this->isFullyConsumed()) {
            $this->status = self::STATUS_FULLY_CONSUMED;
            $this->consumed_at = now();
        } elseif ($this->hasConsumption()) {
            $this->status = self::STATUS_PARTIALLY_CONSUMED;
        } else {
            $this->status = self::STATUS_RESERVED;
        }
        $this->save();
    }

    /**
     * Consume a specific quantity from this reserve.
     *
     * @param float $quantity The quantity to consume
     * @return bool Whether the consumption was successful
     */
    public function consume(float $quantity): bool
    {
        if ($quantity <= 0) {
            return false;
        }

        $remainingQuantity = $this->remaining_quantity;
        
        if ($quantity > $remainingQuantity) {
            return false;
        }

        $this->consumed_quantity += $quantity;
        $this->updateStatusBasedOnConsumption();

        return true;
    }

    /**
     * Release this reserve (return materials to stock).
     */
    public function release(): void
    {
        $this->status = self::STATUS_RELEASED;
        $this->save();
    }
}
