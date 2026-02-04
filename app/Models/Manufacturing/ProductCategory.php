<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductCategory extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Product Category created',
            'updated' => 'Product Category updated',
            'deleted' => 'Product Category deleted',
            'restored' => 'Product Category restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'thumbnail_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }
}
