<?php

namespace App\Models\Manufacturing;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class CostOptimization extends Model
{
    use HasFactory;

    protected $fillable = [
        'formula_id',
        'optimization_date',
        'type',
        'version',
        'items_optimized',
        'savings_amount',
        'created_by'
    ];

    protected $casts = [
        'optimization_date' => 'datetime',
        'items_optimized' => 'array',
        'savings_amount' => 'decimal:2'
    ];

    /**
     * Get the formula that was optimized
     */
    public function formula()
    {
        return $this->belongsTo(ProductAssembly::class, 'formula_id');
    }

    /**
     * Get the user who created the optimization
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
