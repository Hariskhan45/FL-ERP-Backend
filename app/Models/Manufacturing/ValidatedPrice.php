<?php

namespace App\Models\Manufacturing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Inventory\RawProduct;
use App\Models\User;

class ValidatedPrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'validated_price',
        'validation_date',
        'validator_id',
        'source',
        'status'
    ];

    protected $casts = [
        'validation_date' => 'datetime',
        'validated_price' => 'decimal:2'
    ];

    /**
     * Get the raw product/item
     */
    public function item()
    {
        return $this->belongsTo(RawProduct::class, 'item_id');
    }

    /**
     * Get the validator user
     */
    public function validator()
    {
        return $this->belongsTo(User::class, 'validator_id');
    }

    /**
     * Scope for active validated prices
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Get the latest validated price for an item
     */
    public static function getLatestForItem($itemId)
    {
        return static::where('item_id', $itemId)
            ->active()
            ->latest('validation_date')
            ->first();
    }
}
