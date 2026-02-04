<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plugin extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['pluginType'];

    public function pluginType()
    {
        return $this->belongsTo(PluginCategory::class, 'plugin_type_id', 'id');
    }

    public function pluginCategory()
    {
        return $this->belongsTo(PluginCategory::class, 'plugin_type_id');
    }

    public function menus()
    {
        return $this->hasMany(Menu::class);
    }
}
