<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ColorCode extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Color Code created',
            'updated' => 'Color Code updated',
            'deleted' => 'Color Code deleted',
            'restored' => 'Color Code restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function image()
    {
        return $this->belongsTo(Upload::class, 'image_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
