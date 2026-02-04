<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class WasteProduction extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

//    protected $appends = ['wastage_cost'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Waste Production created',
            'updated' => 'Waste Production updated',
            'deleted' => 'Waste Production deleted',
            'restored' => 'Waste Production restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function production()
    {
        return $this->belongsTo(Production::class);
    }

    public function productAssembly()
    {
        return $this->belongsTo(ProductAssembly::class);
    }

//    public function getWastageCostAttribute()
//    {
//        $productAssemblyItems = $this
//            ->production
//            ->productAssembly
//            ->productAssemblyItems()
//            ->where('lab_reference', $this->production->lab_reference)
//            ->sum('cost');
//        return $this->quantity * $productAssemblyItems;
//    }
}
