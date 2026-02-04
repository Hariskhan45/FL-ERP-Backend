<?php

namespace App\Models;

use App\Models\Asset\Asset;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NecessaryService extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }

}
