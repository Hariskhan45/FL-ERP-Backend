<?php

namespace App\Models\Workspace;

use App\Models\General\Upload;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Facades\LogActivity;

class CompanyBranch extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

//    protected $with = ['logo', 'branchType'];

    public function logo()
    {
        return $this->belongsTo(Upload::class, 'logo', 'id');
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function branchType()
    {
        return $this->belongsTo(BranchType::class, 'branch_type_id', 'id');
    }

    public function plugins()
    {
        return $this->hasMany(CompanyPlugin::class, 'branch_id', 'id');
    }
}
