<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillOfQuantityItemType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Bill of Quantity Item Type created',
            'updated' => 'Bill of Quantity Item Type updated',
            'deleted' => 'Bill of Quantity Item Type deleted',
            'restored' => 'Bill of Quantity Item Type restored',
            default => parent::getActivityMessage($event),
        };
    }
}
