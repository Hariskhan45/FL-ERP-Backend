<?php

namespace App\Http\Controllers\API\Workspace;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\User;
use App\Models\Workspace\BranchType;
use App\Models\Workspace\Company;
use App\Models\Workspace\CompanySubscription;
use App\Models\Workspace\Subscription;
use Illuminate\Http\Request;

class CompanyController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Company::query()
                ->with(['companyType', 'companySubType', 'branches', 'subscriptions'])
                ->get();
        }, 'Companies retrieved successfully.', 'Companies retrieval failed.');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $company = Company::query()->create([
                'name' => $request->name,
                'description' => $request->description,
                'user_id' => auth()->user()->id,
            ]);

            $user = User::query()->find($request->user_id);
            $user->company_id = $company->id;
            $user->save();

            /*This is temporary will be linked in future*/
            $companySubscription = new CompanySubscription();
            $companySubscription->company_id = $company->id;
            $companySubscription->subscription_id = Subscription::query()->where('name', 'Enterprise')->first()->id;
            $companySubscription->interval = 'yearly';
            $companySubscription->start_date = now();
            $companySubscription->end_date = now()->addYear();
            $companySubscription->is_active = true;
            $companySubscription->is_trial = false;
            $companySubscription->trial_days = 0;
            $companySubscription->save();


            $company->branches()->createMany($request->branches);
            return $company;
        }, 'Company created successfully.', 'Company creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Company $company)
    {
        return $this->doDBTransaction(function () use ($company) {
            return Company::query()->with(['branches', 'subscriptions'])->find($company->id);
        }, 'Company retrieved successfully.', 'Company retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Company $company)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Company $company)
    {
        return $this->doDBTransaction(function () use ($request, $company) {
            $company->update($request->all());
            return $company->load(['companyType', 'companySubType', 'branches', 'subscriptions']);
        }, 'Company updated successfully.', 'Company update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Company $company)
    {
        //
    }

    public function companyList(User $user)
    {
        return $this->doDBTransaction(function () use ($user) {
            return $user->company()->with('branches')->get();
        }, 'Companies retrieved successfully.', 'Companies retrieval failed.');
    }

    public function branchList(User $user)
    {
        return $this->doDBTransaction(function () use ($user) {
            return $user->company->branches;
        }, 'Branches retrieved successfully.', 'Branches retrieval failed.');
    }

    public function branchTypeList(User $user)
    {
        return $this->doDBTransaction(function () use ($user) {
            return BranchType::all();
        }, 'Branch Types retrieved successfully.', 'Branch Types retrieval failed.');
    }
}
