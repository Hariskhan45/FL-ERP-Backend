<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PluginCategory extends Model
{
    use HasFactory;

    public function plugins()
    {
        return $this->hasMany(Plugin::class, 'plugin_type_id');
    }
}
