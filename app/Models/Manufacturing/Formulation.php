<?php

namespace App\Models\Manufacturing;

use App\Models\Admin\Attachment;
use App\Models\BaseModel;
use App\Models\Manufacturing\ColorCode;
use App\Models\Manufacturing\ProductCategory;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\VersionIngredient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Formulation extends BaseModel
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];
    protected $appends = ['used'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Formulation created',
            'updated' => 'Formulation updated',
            'deleted' => 'Formulation deleted',
            'restored' => 'Formulation restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function getStockQuantityAttribute()
    {
        return getFinishStockQuantity($this->id);
    }

    public function getUsedAttribute()
    {
        return Production::query()->where('formulation_id', $this->id)->count();
    }

    public function category()
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function formulationItems()
    {
        return $this->hasMany(VersionIngredient::class, 'formulation_id');
    }

    public function versionCosts()
    {
        return $this->hasMany(VersionCost::class, 'formulation_id');
    }

    public function colorCode()
    {
        return $this->belongsTo(ColorCode::class, 'color_code_id');
    }

    public function productions()
    {
        return $this->hasMany(Production::class, 'formulation_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeCompany($query)
    {
        return $query->where('company_id', auth()->user()->company_id);
    }

    public function scopeBranch($query)
    {
        return $query->where('branch_id', auth()->user()->branch_id);
    }

    public function versions()
    {
        return $this->hasMany(FormulationVersion::class, 'formulation_id');
    }

    public function currentVersion()
    {
        return $this->belongsTo(FormulationVersion::class, 'current_version_id');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'source');
    }
}