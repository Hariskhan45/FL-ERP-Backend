<?php

namespace App\Models;

use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\Formulation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowItemConsumption extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'workflow_id',
        'raw_product_id',
        'formula_id',
        'formula_version',
        'quantity_consumed',
        'is_extra',
        'extra_note',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'quantity_consumed' => 'decimal:4',
        'is_extra' => 'boolean',
    ];

    /**
     * Get the workflow that this consumption belongs to.
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get the raw product that was consumed.
     */
    public function rawProduct(): BelongsTo
    {
        return $this->belongsTo(RawProduct::class);
    }

    /**
     * Get the formulation associated with this consumption.
     */
    public function formulation(): BelongsTo
    {
        return $this->belongsTo(Formulation::class, 'formula_id');
    }

    /**
     * Validation rules for consumption quantities.
     */
    public static function getValidationRules(): array
    {
        return [
            'workflow_id' => 'required|exists:workflows,id',
            'raw_product_id' => 'required|exists:raw_products,id',
            'formula_id' => 'nullable|exists:formulations,id',
            'formula_version' => 'nullable|string|max:50',
            'quantity_consumed' => 'required|numeric|min:0|max:999999.9999',
            'is_extra' => 'boolean',
            'extra_note' => 'nullable|string|max:1000',
        ];
    }

    /**
     * Get the expected quantity from formulation.
     */
    public function getExpectedQuantity(): float
    {
        if (!$this->formulation) {
            return 0;
        }

        // Get the expected quantity from formulation items
        $formulationItem = $this->formulation->formulationItems()
            ->where('raw_product_id', $this->raw_product_id)
            ->first();

        return $formulationItem ? $formulationItem->quantity : 0;
    }

    /**
     * Calculate variance from expected quantity.
     */
    public function getQuantityVariance(): float
    {
        $expected = $this->getExpectedQuantity();
        return $this->quantity_consumed - $expected;
    }

    /**
     * Get variance percentage.
     */
    public function getVariancePercentage(): float
    {
        $expected = $this->getExpectedQuantity();
        
        if ($expected == 0) {
            return $this->quantity_consumed > 0 ? 100 : 0;
        }

        return (($this->quantity_consumed - $expected) / $expected) * 100;
    }

    /**
     * Check if consumption is within acceptable variance.
     */
    public function isWithinAcceptableVariance(float $tolerancePercentage = 5): bool
    {
        $variancePercentage = abs($this->getVariancePercentage());
        return $variancePercentage <= $tolerancePercentage;
    }

    /**
     * Get remaining quantity available for this raw product.
     */
    public function getRemainingQuantity(): float
    {
        // This would typically check inventory levels
        // For now, return the raw product's available quantity
        return $this->rawProduct->available_quantity ?? 0;
    }

    /**
     * Calculate total consumption for this raw product in the workflow.
     */
    public function getTotalWorkflowConsumption(): float
    {
        return self::where('workflow_id', $this->workflow_id)
                   ->where('raw_product_id', $this->raw_product_id)
                   ->sum('quantity_consumed');
    }

    /**
     * Scope for extra consumptions.
     */
    public function scopeExtra($query)
    {
        return $query->where('is_extra', true);
    }

    /**
     * Scope for standard consumptions.
     */
    public function scopeStandard($query)
    {
        return $query->where('is_extra', false);
    }

    /**
     * Scope for consumptions with variance above threshold.
     */
    public function scopeHighVariance($query, float $threshold = 10)
    {
        return $query->whereRaw('ABS(((quantity_consumed - expected_quantity) / expected_quantity) * 100) > ?', [$threshold]);
    }

    /**
     * Boot method for model events.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($consumption) {
            // Validate quantity is not negative
            if ($consumption->quantity_consumed < 0) {
                throw new \InvalidArgumentException('Quantity consumed cannot be negative');
            }
        });

        static::updating(function ($consumption) {
            // Validate quantity is not negative
            if ($consumption->quantity_consumed < 0) {
                throw new \InvalidArgumentException('Quantity consumed cannot be negative');
            }
        });
    }
}
