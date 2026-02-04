<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Admin\Policy;
use App\Models\Admin\UserPolicyAssignment;
use App\Models\HRM\Employee;
use App\Models\HRM\EmployeeSalaryComponent;
use App\Models\HRM\EmployeeAttendance;
use App\Models\Workspace\Company;
use App\Models\Workspace\CompanyBranch;
use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, HasRoles, HasBranchScope;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [];

    protected $with = ['roles'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function employee()
    {
        return $this->hasOne(Employee::class, 'user_id', 'id');
    }

    public function userRole()
    {
        return $this->belongsTo(UserRole::class, 'user_role_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function oldPermissions()
    {
        return $this->hasMany(OldPermission::class);
    }

    public function company()
    {
        return $this->hasOne(Company::class, 'user_id', 'id')->with('subscriptions');
    }

    public function registeredCompany()
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function registeredBranch()
    {
        return $this->belongsTo(CompanyBranch::class, 'branch_id', 'id');
    }

    public function loginRules()
    {
        return $this->hasMany(UserLoginRule::class, 'user_id', 'id');
    }

    public function favouritePlugins()
    {
        return $this->hasMany(UserFavouritePlugin::class, 'user_id', 'id');
    }

    public function salaryComponents()
    {
        return $this->hasMany(EmployeeSalaryComponent::class);
    }

    public function currentAttendance()
    {
        return $this->hasOne(EmployeeAttendance::class)->whereDate('attendance_date', now()->toDateString());
    }

    /**
     * Get all policy assignments for this user.
     */
    public function policyAssignments()
    {
        return $this->hasMany(UserPolicyAssignment::class);
    }

    /**
     * Get active policy assignments for this user.
     */
    public function activePolicyAssignments()
    {
        return $this->hasMany(UserPolicyAssignment::class)
            ->where('is_active', true)
            ->where('status', 'active');
    }

    /**
     * Get all policies assigned to this user (through assignments).
     */
    public function policies()
    {
        return $this->belongsToMany(Policy::class, 'user_policy_assignments')
            ->withPivot('is_active', 'status', 'assigned_at', 'expires_at', 'assigned_by')
            ->withTimestamps();
    }

    /**
     * Get all active policies for this user.
     */
    public function activePolicies()
    {
        return $this->belongsToMany(Policy::class, 'user_policy_assignments')
            ->wherePivot('is_active', true)
            ->wherePivot('status', 'active')
            ->where(function ($query) {
                $query->whereNull('user_policy_assignments.expires_at')
                    ->orWhere('user_policy_assignments.expires_at', '>', now());
            })
            ->withPivot('is_active', 'status', 'assigned_at', 'expires_at')
            ->withTimestamps();
    }

    /**
     * Check if user has a specific policy.
     */
    public function hasPolicy(string $policySlug): bool
    {
        return $this->activePolicies()
            ->where('slug', $policySlug)
            ->exists();
    }

    /**
     * Check if user has a specific permission through their policies.
     */
    public function hasPolicyPermission(string $permissionName, ?string $level = null): bool
    {
        $query = $this->activePolicies()
            ->whereHas('permissions', function ($q) use ($permissionName, $level) {
                $q->where('name', $permissionName);
                if ($level) {
                    $q->wherePivot('level', $level);
                }
            });

        return $query->exists();
    }

    /**
     * Get all permissions from user's active policies.
     */
    public function getPolicyPermissions()
    {
        $policyIds = $this->activePolicies()->pluck('policies.id');

        return \App\Models\Admin\Permission::query()
            ->whereHas('policies', function ($q) use ($policyIds) {
                $q->whereIn('policies.id', $policyIds);
            })
            ->with(['policies' => function ($q) use ($policyIds) {
                $q->whereIn('policies.id', $policyIds);
            }])
            ->get();
    }

    /**
     * Check if user can perform action based on permission level.
     */
    public function canPerformAction(string $permissionName, string $action): bool
    {
        $levelHierarchy = ['read' => 1, 'write' => 2, 'delete' => 3, 'approve' => 4];
        $requiredLevel = $levelHierarchy[$action] ?? 1;

        $policyIds = $this->activePolicies()->pluck('policies.id');

        $maxLevel = \DB::table('policy_permissions')
            ->whereIn('policy_id', $policyIds)
            ->whereIn('permission_id', function ($q) use ($permissionName) {
                $q->select('id')
                    ->from('permissions')
                    ->where('name', $permissionName);
            })
            ->get()
            ->map(function ($row) use ($levelHierarchy) {
                return $levelHierarchy[$row->level] ?? 0;
            })
            ->max();

        return $maxLevel >= $requiredLevel;
    }
}
