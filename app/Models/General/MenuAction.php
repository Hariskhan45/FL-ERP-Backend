<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuAction extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    public function pluginCategory()
    {
        return $this->belongsTo(PluginCategory::class);
    }

    public function plugin()
    {
        return $this->belongsTo(Plugin::class);
    }

    public function menu()
    {
        return $this->belongsTo(Menu::class);
    }
}
