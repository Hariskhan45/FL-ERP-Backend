<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class TaxCategory extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Tax Category created',
            'updated' => 'Tax Category updated',
            'deleted' => 'Tax Category deleted',
            'restored' => 'Tax Category restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }
}
