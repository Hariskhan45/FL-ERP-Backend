<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LogisticsPayment extends Model
{
    protected $fillable = [
        'source_type',
        'source_id', 
        'description',
        'quantity',
        'unit_price',
        'total_cost'
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'total_cost' => 'decimal:2'
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
