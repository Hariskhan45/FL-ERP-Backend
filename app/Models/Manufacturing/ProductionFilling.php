<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductionFilling extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Production Filling created',
            'updated' => 'Production Filling updated',
            'deleted' => 'Production Filling deleted',
            'restored' => 'Production Filling restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function production()
    {
        return $this->belongsTo(Production::class, 'production_id');
    }
}
