<?php

namespace App\Models\Manufacturing;

use App\Models\Admin\Attachment;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductAssembly extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $appends = ['used'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Product Assembly created',
            'updated' => 'Product Assembly updated',
            'deleted' => 'Product Assembly deleted',
            'restored' => 'Product Assembly restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function getStockQuantityAttribute()
    {
        return getFinishStockQuantity($this->id);
    }

    public function getUsedAttribute()
    {
        return Production::query()->where('product_assembly_id', $this->id)->count();
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function productAssemblyItems()
    {
        return $this->hasMany(ProductAssemblyItem::class, 'product_assembly_id');
    }

    public function colorCode()
    {
        return $this->belongsTo(ColorCode::class, 'color_code_id');
    }

    public function productions()
    {
        return $this->hasMany(Production::class, 'product_assembly_id');
    }

    public function scopeCompany($query)
    {
        return $query->where('company_id', auth()->user()->company_id);
    }

    public function scopeBranch($query)
    {
        return $query->where('branch_id', auth()->user()->branch_id);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'source');
    }
}
