<?php

namespace App\Models\General;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Upload extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Upload created',
            'updated' => 'Upload updated',
            'deleted' => 'Upload deleted',
            'restored' => 'Upload restored',
            default => parent::getActivityMessage($event),
        };
    }

}
