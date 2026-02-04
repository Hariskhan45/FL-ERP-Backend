<?php

namespace App\Models\Finance;

use App\Enums\EventTypeEnum;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Account extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $with = ['createdBy', 'updatedBy'];

    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('code');
        });

        static::addGlobalScope('company', function ($query) {
            $userRoles = auth()->user()->roles->pluck('name');
            if (!$userRoles->contains('Super Admin') && !$userRoles->contains('Admin')) {
                $query->where('company_id', auth()->user()->company_id);
            }
        });

        static::addGlobalScope('branch', function ($query) {
            $userRoles = auth()->user()->roles->pluck('name');
            if (!$userRoles->contains('Super Admin') && !$userRoles->contains('Admin')) {
                $query->where(function ($query) {
                    $query->where('branch_id', auth()->user()->branch_id)
                        ->orWhere('branch_id', 0);
                });
            }
        });

        static::creating(function ($model) {
            $user = auth()->user();
            $model->created_by = $user->id;
            $model->updated_by = $user->id;
            $model->company_id = $user->company_id;
            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::updating(function ($model) {
            $user = auth()->user();
            $model->updated_by = $user->id;
            $model->company_id = $user->company_id;
            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::saving(function ($model) {
            $user = auth()->user();
            $model->company_id = $user->company_id;
            $model->branch_id = request()->has('branch_id') ? request('branch_id') : ($user->branch_id ?? 0);
        });

        static::created(function ($model) {
            self::recordActivity($model, 'Account created', EventTypeEnum::CREATED->value);
        });

        static::updated(function ($model) {
            self::recordActivity($model, 'Account updated', EventTypeEnum::UPDATED->value);
        });

        static::deleted(function ($model) {
            self::recordActivity($model, 'Account deleted', EventTypeEnum::DELETED->value);
        });

        static::restored(function ($model) {
            self::recordActivity($model, 'Account restored', EventTypeEnum::RESTORED->value);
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

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the parent account associated with the account.
     */
    public function parent()
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Account::class, 'parent_id')->with('transactions');
    }

    /**
     * Recursive, load all descendants
     */
    public function accounts()
    {
        return $this->children()->with('accounts');
    }

    public function transactions()
    {
        return $this->hasMany(AccountTransaction::class, 'account_id');
    }

    public function isLeafNode()
    {
        return $this->children()->count() === 0;
    }

    public function allLeafAccounts()
    {
        $leafAccounts = collect();

        // If the current account is a leaf node, add it to the collection
        if ($this->isLeafNode()) {
            $leafAccounts->push($this);
        } else {
            // Recursively check each child and gather their leaf nodes
            foreach ($this->children as $child) {
                $leafAccounts = $leafAccounts->merge($child->allLeafAccounts());
            }
        }

        return $leafAccounts;
    }


    public static function getLeafAccounts($accountCode)
    {
        $accountDetail = self::query()->where('code', $accountCode)->first();
        return $accountDetail->allLeafAccounts();
    }

    public function accountType()
    {
        return $this->belongsTo(AccountType::class, 'account_type_id');
    }
}
