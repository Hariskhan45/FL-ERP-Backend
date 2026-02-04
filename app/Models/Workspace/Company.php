<?php

namespace App\Models\Workspace;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Facades\LogActivity;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['subscriptions', 'companyType', 'companySubType'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($company) {
            $company->user_id = auth()->id();
            $company->company_code = 'C-' . time() . '-' . rand(10 * 45, 100 * 98);
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branches()
    {
        return $this->hasMany(CompanyBranch::class)->with('branchType', 'logo', 'plugins');
    }

    public function subscriptions()
    {
        return $this->hasMany(CompanySubscription::class)->orderBy('created_at', 'desc');
    }

    public function plugins()
    {
        return $this->hasMany(CompanyPlugin::class);
    }

    public function companyType()
    {
        return $this->belongsTo(CompanyType::class);
    }

    public function companySubType()
    {
        return $this->belongsTo(CompanySubType::class);
    }
}
