<?php

namespace App\Models\Purchase;

use App\Models\Asset\Asset;
use App\Models\BaseModel;
use App\Models\Finance\TaxCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GoodReceiveNoteService extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Good Receive Note Service created',
            'updated' => 'Good Receive Note Service updated',
            'deleted' => 'Good Receive Note Service deleted',
            'restored' => 'Good Receive Note Service restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function goodReceiveNote()
    {
        return $this->belongsTo(GoodReceiveNote::class);
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class);
    }
}
