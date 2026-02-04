<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use App\Models\Inventory\Unit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillOfQuantityItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['billOfQuantityItemType', 'unit'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Bill of Quantity Item created',
            'updated' => 'Bill of Quantity Item updated',
            'deleted' => 'Bill of Quantity Item deleted',
            'restored' => 'Bill of Quantity Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the bill of quantity that owns the BillOfQuantityItem
     */
    public function billOfQuantity()
    {
        return $this->belongsTo(BillOfQuantity::class);
    }

    /**
     * Get the bill of quantity item type that owns the BillOfQuantityItem
     */
    public function billOfQuantityItemType()
    {
        return $this->belongsTo(BillOfQuantityItemType::class);
    }

    /**
     * Get the unit that owns the BillOfQuantityItem
     */
    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }
}
