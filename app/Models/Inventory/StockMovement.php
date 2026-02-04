<?php

namespace App\Models\Inventory;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StockMovement extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'branch_id',
        'raw_product_id',
        'movement_type',
        'quantity',
        'reference_type',
        'reference_id',
        'notes',
        'movement_date',
        'created_by',
        'updated_by'
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'movement_date' => 'datetime',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Stock Movement created',
            'updated' => 'Stock Movement updated',
            'deleted' => 'Stock Movement deleted',
            'restored' => 'Stock Movement restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the raw product associated with this stock movement.
     */
    public function rawProduct()
    {
        return $this->belongsTo(RawProduct::class, 'raw_product_id');
    }

    /**
     * Create a stock movement record
     */
    public static function createMovement(
        int $rawProductId,
        string $movementType,
        float $quantity,
        string $referenceType,
        int $referenceId,
        string $notes = null
    ) {
        return self::create([
            'company_id' => auth()->user()->company_id ?? null,
            'branch_id' => auth()->user()->branch_id ?? null,
            'raw_product_id' => $rawProductId,
            'movement_type' => $movementType,
            'quantity' => $quantity,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'movement_date' => now(),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Scope for incoming stock movements
     */
    public function scopeIncoming($query)
    {
        return $query->where('movement_type', 'in');
    }

    /**
     * Scope for outgoing stock movements
     */
    public function scopeOutgoing($query)
    {
        return $query->where('movement_type', 'out');
    }

    /**
     * Scope for specific raw product
     */
    public function scopeForProduct($query, $rawProductId)
    {
        return $query->where('raw_product_id', $rawProductId);
    }
} 