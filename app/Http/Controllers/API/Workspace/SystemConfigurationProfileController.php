<?php

namespace App\Http\Controllers\API\Workspace;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Workspace\SystemConfigurationProfile;
use App\Models\Workspace\CompanyBranch;
use Illuminate\Http\Request;

class SystemConfigurationProfileController extends BaseAPIController
{
    /**
     * Display a listing of configuration profiles for the user's company.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $companyId = auth()->user()->company_id;
            
            return SystemConfigurationProfile::query()
                ->where('company_id', $companyId)
                ->with(['createdByUser', 'updatedByUser', 'branches', 'settings'])
                ->orderBy('name')
                ->get();
        }, 'Configuration profiles retrieved successfully.', 'Configuration profiles retrieval failed.');
    }

    /**
     * Store a newly created configuration profile.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:system_configuration_profiles,name,NULL,id,company_id,' . auth()->user()->company_id,
            'description' => 'nullable|string',
            'settings' => 'nullable|array',
            'settings.*.key' => 'required_with:settings|string|max:255',
            'settings.*.value' => 'required_with:settings',
            'settings.*.category' => 'required_with:settings|string|max:255',
            'settings.*.type' => 'nullable|string|in:string,integer,boolean,decimal,json,array',
            'settings.*.description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        return $this->doDBTransaction(function () use ($validated) {
            $validated['company_id'] = auth()->user()->company_id;
            $validated['created_by'] = auth()->user()->id;
            $validated['updated_by'] = auth()->user()->id;
            $validated['is_active'] = $validated['is_active'] ?? true;

            $profile = SystemConfigurationProfile::query()->create([
                'company_id' => $validated['company_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'],
                'created_by' => $validated['created_by'],
                'updated_by' => $validated['updated_by'],
            ]);

            // Create settings if provided
            if (isset($validated['settings']) && is_array($validated['settings'])) {
                foreach ($validated['settings'] as $setting) {
                    $profile->setSetting(
                        $setting['key'],
                        $setting['value'],
                        $setting['category'],
                        $setting['type'] ?? 'string',
                        $setting['description'] ?? null
                    );
                }
            }

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile created successfully.', 'Configuration profile creation failed.');
    }

    /**
     * Display the specified configuration profile.
     */
    public function show(SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        return $this->doDBTransaction(function () use ($profile) {
            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile retrieved successfully.', 'Configuration profile retrieval failed.');
    }

    /**
     * Update the specified configuration profile.
     */
    public function update(Request $request, SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:system_configuration_profiles,name,' . $profile->id . ',id,company_id,' . auth()->user()->company_id,
            'description' => 'nullable|string',
            'settings' => 'nullable|array',
            'settings.*.key' => 'required_with:settings|string|max:255',
            'settings.*.value' => 'required_with:settings',
            'settings.*.category' => 'required_with:settings|string|max:255',
            'settings.*.type' => 'nullable|string|in:string,integer,boolean,decimal,json,array',
            'settings.*.description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        return $this->doDBTransaction(function () use ($profile, $validated) {
            $profile->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? $profile->description,
                'is_active' => $validated['is_active'] ?? $profile->is_active,
                'updated_by' => auth()->user()->id,
            ]);

            // Update settings if provided
            if (isset($validated['settings']) && is_array($validated['settings'])) {
                // Delete old settings
                $profile->settings()->delete();

                // Create new settings
                foreach ($validated['settings'] as $setting) {
                    $profile->setSetting(
                        $setting['key'],
                        $setting['value'],
                        $setting['category'],
                        $setting['type'] ?? 'string',
                        $setting['description'] ?? null
                    );
                }
            }

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile updated successfully.', 'Configuration profile update failed.');
    }

    /**
     * Delete the specified configuration profile.
     * Can only be deleted if not assigned to any branches.
     */
    public function destroy(SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        // Check if profile is assigned to any branches
        if ($profile->branches()->exists()) {
            return $this->sendError('Cannot delete profile that is assigned to branches. Please unassign first.', 422);
        }

        return $this->doDBTransaction(function () use ($profile) {
            $profile->delete();
            return true;
        }, 'Configuration profile deleted successfully.', 'Configuration profile deletion failed.');
    }

    /**
     * Activate a configuration profile.
     */
    public function activate(SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        return $this->doDBTransaction(function () use ($profile) {
            $profile->update([
                'is_active' => true,
                'updated_by' => auth()->user()->id
            ]);

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile activated successfully.', 'Configuration profile activation failed.');
    }

    /**
     * Deactivate a configuration profile.
     */
    public function deactivate(SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        return $this->doDBTransaction(function () use ($profile) {
            $profile->update([
                'is_active' => false,
                'updated_by' => auth()->user()->id
            ]);

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile deactivated successfully.', 'Configuration profile deactivation failed.');
    }

    /**
     * Assign configuration profile to a branch.
     * Only one profile can be assigned to a branch at a time.
     */
    public function assignToBranch(Request $request, SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        $validated = $request->validate([
            'branch_id' => 'required|exists:company_branches,id',
        ]);

        return $this->doDBTransaction(function () use ($profile, $validated) {
            $branchId = $validated['branch_id'];

            // Verify the branch belongs to the user's company
            $branch = CompanyBranch::where('id', $branchId)
                ->where('company_id', auth()->user()->company_id)
                ->first();

            if (!$branch) {
                return $this->sendError('Branch not found or does not belong to your company.', 404);
            }

            // Unassign any existing profile from this branch
            $branch->configurationProfiles()->detach();

            // Assign the new profile
            $profile->branches()->attach($branchId);

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile assigned to branch successfully.', 'Configuration profile assignment failed.');
    }

    /**
     * Unassign configuration profile from a branch.
     */
    public function unassignFromBranch(Request $request, SystemConfigurationProfile $profile)
    {
        // Verify the profile belongs to the user's company
        if ($profile->company_id !== auth()->user()->company_id) {
            return $this->sendError('Unauthorized', 403);
        }

        $validated = $request->validate([
            'branch_id' => 'required|exists:company_branches,id',
        ]);

        return $this->doDBTransaction(function () use ($profile, $validated) {
            $branchId = $validated['branch_id'];

            // Verify the branch belongs to the user's company
            $branch = CompanyBranch::where('id', $branchId)
                ->where('company_id', auth()->user()->company_id)
                ->first();

            if (!$branch) {
                return $this->sendError('Branch not found or does not belong to your company.', 404);
            }

            // Unassign the profile
            $profile->branches()->detach($branchId);

            return $profile->load(['createdByUser', 'updatedByUser', 'branches', 'settings']);
        }, 'Configuration profile unassigned from branch successfully.', 'Configuration profile unassignment failed.');
    }
}
