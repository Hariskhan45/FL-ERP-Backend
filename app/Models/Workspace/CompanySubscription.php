<?php

namespace App\Models\Workspace;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Facades\LogActivity;

class CompanySubscription extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['subscriptionPlan'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function subscriptionPlan()
    {
        return $this->belongsTo(Subscription::class, 'subscription_id', 'id');
    }
}
