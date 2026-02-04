<?php

namespace App\Models\HRM;

use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;
use App\Models\BaseModel;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Currency;
use App\Models\General\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Employee extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['thumbnail', 'documents.document', 'department', 'bankAccounts', 'designation', 'country', 'state', 'city', 'activePolicyAssignment.attendancePolicy'];
    protected $appends = ['official_information'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee created',
            'updated' => 'Employee updated',
            'deleted' => 'Employee deleted',
            'restored' => 'Employee restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class, 'employee_id', 'id')->with('document');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->active();
    }

    public function thumbnail()
    {
        return $this->belongsTo(Upload::class, 'image_id', 'id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    public function designation()
    {
        return $this->belongsTo(Designation::class, 'designation_id', 'id');
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id', 'id');
    }

    public function country()
    {
        return $this->belongsTo(Country::class, 'country_id', 'id');
    }

    public function state()
    {
        return $this->belongsTo(State::class, 'state_id', 'id');
    }

    public function city()
    {
        return $this->belongsTo(City::class, 'city_id', 'id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class, 'account_of_id', 'id')->with(['bank', 'currency']);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class, 'relation_id', 'id')->where('relation_type', 5);
    }

    public function policyAssignments()
    {
        return $this->hasMany(EmployeePolicyAssignment::class);
    }

    public function activePolicyAssignment()
    {
        return $this->hasOne(EmployeePolicyAssignment::class)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', now()->toDateString());
            })
            ->where('start_date', '<=', now()->toDateString())
            ->latest('start_date');
    }

    public function getOfficialInformationAttribute()
    {
        return [
            'host_country_phone' => $this->host_country_phone,
            'origin_country_phone' => $this->origin_country_phone,
            'date_of_birth' => $this->date_of_birth,
            'host_country_id_number' => $this->host_country_id_number,
            'host_country_identity_expiry' => $this->host_country_identity_expiry,
            'origin_country_id_number' => $this->origin_country_id_number,
            'origin_country_identity_expiry' => $this->origin_country_identity_expiry,
            'nationality' => $this->nationality,
            'passport_number' => $this->passport_number,
            'passport_expiry' => $this->passport_expiry,
            'visa_type' => $this->visa_type,
            'visa_expiry' => $this->visa_expiry,
            'labour_card_number' => $this->labour_card_number,
            'employee_code' => $this->employee_code,
            'date_of_joining' => $this->date_of_joining,
            'department' => $this->department ? $this->department->name : null,
            'designation' => $this->designation ? $this->designation->name : null,
        ];
    }
}
