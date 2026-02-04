<?php

namespace App\Models\Workspace;

use App\Models\General\Menu;
use App\Models\General\Plugin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Facades\LogActivity;

class CompanyPlugin extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'configurations' => 'array'
    ];

    protected $with = ['plugin'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function plugin()
    {
        return $this->belongsTo(Plugin::class);
    }

    public function branch()
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id', 'id');
    }

    public function menus()
    {
        return $this->hasMany(Menu::class, 'plugin_id', 'plugin_id');
    }
}
