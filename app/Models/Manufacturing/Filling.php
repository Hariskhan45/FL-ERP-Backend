<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use App\Models\HRM\WorkingShift;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Filling extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['productAssembly.category', 'productAssembly.colorCode'];
//    protected $with = ['productAssembly.category', 'productAssembly.colorCode', 'workingShift', 'fillingItems', 'fillingCalculations'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Filling created',
            'updated' => 'Filling updated',
            'deleted' => 'Filling deleted',
            'restored' => 'Filling restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function formulation()
    {
        return $this->belongsTo(Formulation::class);
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class);
    }

    public function workingShift()
    {
        return $this->belongsTo(WorkingShift::class, 'filling_shift_id');
    }

    public function fillingItems()
    {
        return $this->hasMany(FillingItem::class)->with('product', 'unit');
    }

    public function scopeCompleted($query)
    {
        return $query->where('is_active', 0);
    }

    public function fillingCalculations()
    {
        return $this->hasMany(FillingCalculation::class)->with('product', 'unit', 'production');
    }

    public function productionFillings()
    {
        return $this->hasMany(ProductionFilling::class, 'filling_id')->with('production');
    }

    public function scopePending($query)
    {
        return $query->where('is_active', 1);
    }
}
