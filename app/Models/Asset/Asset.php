<?php

namespace App\Models\Asset;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Asset extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Asset created',
            'updated' => 'Asset updated',
            'deleted' => 'Asset deleted',
            'restored' => 'Asset restored',
            default => parent::getActivityMessage($event),
        };
    }
}
