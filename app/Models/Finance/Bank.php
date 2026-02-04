<?php

namespace App\Models\Finance;

use App\Enums\EventTypeEnum;
use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Facades\LogActivity;

class Bank extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];
    protected $with = ['createdBy', 'updatedBy'];
    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('created_at', 'desc');
        });

//        static::addGlobalScope('company', function ($query) {
//            $userRoles = auth()->user()->roles->pluck('name');
//            if (!$userRoles->contains('Super Admin') && !$userRoles->contains('Admin')) {
//                $query->where('company_id', auth()->user()->company_id);
//            }
//        });
//
//        static::addGlobalScope('branch', function ($query) {
//            $userRoles = auth()->user()->roles->pluck('name');
//            if (!$userRoles->contains('Super Admin') && !$userRoles->contains('Admin')) {
//                $query->where(function ($query) {
//                    $query->where('branch_id', auth()->user()->branch_id)
//                        ->orWhere('branch_id', 0);
//                });
//            }
//        });

        static::creating(function ($model) {
            $user = auth()->user();
            $model->created_by = $user->id;
            $model->updated_by = $user->id;
//            $model->company_id = $user->company_id;
//            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::updating(function ($model) {
            $user = auth()->user();
            $model->updated_by = $user->id;
//            $model->company_id = $user->company_id;
//            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::saving(function ($model) {
            $user = auth()->user();
//            $model->company_id = $user->company_id;
//            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::created(function ($model) {
            self::recordActivity($model, 'Bank created', EventTypeEnum::CREATED->value);
        });

        static::updated(function ($model) {
            self::recordActivity($model, 'Bank updated', EventTypeEnum::UPDATED->value);
        });

        static::deleted(function ($model) {
            self::recordActivity($model, 'Bank deleted', EventTypeEnum::DELETED->value);
        });

        static::restored(function ($model) {
            self::recordActivity($model, 'Bank restored', EventTypeEnum::RESTORED->value);
        });
    }

    public static function recordActivity($model, $description, $eventType)
    {
        $userModel = auth()->user();
        activity()
            ->causedBy($userModel)
            ->performedOn($model)
            ->event($eventType)
            ->withProperties(['event' => $eventType])
            ->log($description);
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function state()
    {
        return $this->belongsTo(State::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
