<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attachment extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['file'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Attachment created',
            'updated' => 'Attachment updated',
            'deleted' => 'Attachment deleted',
            'restored' => 'Attachment restored',
            default => parent::getActivityMessage($event),
        };
    }

//    public function source()
//    {
//        return $this->morphTo();
//    }

    public function file()
    {
        return $this->belongsTo(Upload::class, 'file_id');
    }
}
