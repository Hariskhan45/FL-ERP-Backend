<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ColorCategory extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Color Category created',
            'updated' => 'Color Category updated',
            'deleted' => 'Color Category deleted',
            'restored' => 'Color Category restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function colors()
    {
        return $this->hasMany(ColorCode::class, 'color_category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
