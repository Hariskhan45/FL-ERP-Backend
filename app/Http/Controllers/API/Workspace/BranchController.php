<?php

namespace App\Http\Controllers\API\Workspace;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Workspace\CompanyBranch;
use App\Models\Workspace\BranchType;
use Illuminate\Http\Request;

class BranchController extends BaseAPIController
{
    /**
     * Display a listing of branches for a company.
     */
    public function index($companyId)
    {
        return $this->doDBTransaction(function () use ($companyId) {
            return CompanyBranch::query()
                ->where('company_id', $companyId)
                ->with(['branchType', 'company'])
                ->get();
        }, 'Branches retrieved successfully.', 'Branches retrieval failed.');
    }

    /**
     * Store a newly created branch.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'branch_type_id' => 'required|exists:branch_types,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'country_id' => 'nullable|exists:countries,id',
            'state_id' => 'nullable|exists:states,id',
            'city_id' => 'nullable|exists:cities,id',
            'address' => 'nullable|string',
            'postal_code' => 'nullable|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'website' => 'nullable|url',
            'currency' => 'required|string|max:10',
            'timezone' => 'required|string',
            'date_format' => 'required|string',
            'time_format' => 'required|string',
            'week_start' => 'required|string',
            'language' => 'required|string',
            'invoice_prefix' => 'required|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        return $this->doDBTransaction(function () use ($validated) {
            $validated['created_by'] = auth()->user()->id;
            $validated['updated_by'] = auth()->user()->id;
            $validated['is_active'] = $validated['is_active'] ?? true;

            $branch = CompanyBranch::query()->create($validated);

            return $branch->load(['branchType', 'company']);
        }, 'Branch created successfully.', 'Branch creation failed.');
    }

    /**
     * Display the specified branch.
     */
    public function show(CompanyBranch $branch)
    {
        return $this->doDBTransaction(function () use ($branch) {
            return $branch->load(['branchType', 'company']);
        }, 'Branch retrieved successfully.', 'Branch retrieval failed.');
    }

    /**
     * Update the specified branch.
     */
    public function update(Request $request, CompanyBranch $branch)
    {
        $validated = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'branch_type_id' => 'required|exists:branch_types,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'country_id' => 'nullable|exists:countries,id',
            'state_id' => 'nullable|exists:states,id',
            'city_id' => 'nullable|exists:cities,id',
            'address' => 'nullable|string',
            'postal_code' => 'nullable|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'website' => 'nullable|url',
            'currency' => 'required|string|max:10',
            'timezone' => 'required|string',
            'date_format' => 'required|string',
            'time_format' => 'required|string',
            'week_start' => 'required|string',
            'language' => 'required|string',
            'invoice_prefix' => 'required|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        return $this->doDBTransaction(function () use ($branch, $validated) {
            $validated['updated_by'] = auth()->user()->id;
            $branch->update($validated);

            return $branch->load(['branchType', 'company']);
        }, 'Branch updated successfully.', 'Branch update failed.');
    }

    /**
     * Delete the specified branch.
     */
    public function destroy(CompanyBranch $branch)
    {
        return $this->doDBTransaction(function () use ($branch) {
            $branch->delete();
            return true;
        }, 'Branch deleted successfully.', 'Branch deletion failed.');
    }

    /**
     * Get branch types.
     */
    public function getBranchTypes()
    {
        return $this->doDBTransaction(function () {
            return BranchType::all();
        }, 'Branch types retrieved successfully.', 'Branch types retrieval failed.');
    }

    /**
     * Activate the specified branch.
     */
    public function activate(CompanyBranch $branch)
    {
        return $this->doDBTransaction(function () use ($branch) {
            $branch->update([
                'is_active' => true,
                'updated_by' => auth()->user()->id
            ]);

            return $branch->load(['branchType', 'company']);
        }, 'Branch activated successfully.', 'Branch activation failed.');
    }

    /**
     * Deactivate the specified branch.
     */
    public function deactivate(CompanyBranch $branch)
    {
        return $this->doDBTransaction(function () use ($branch) {
            $branch->update([
                'is_active' => false,
                'updated_by' => auth()->user()->id
            ]);

            return $branch->load(['branchType', 'company']);
        }, 'Branch deactivated successfully.', 'Branch deactivation failed.');
    }
}
