<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\FormulationVersion;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\VersionIngredient;
use App\Models\Manufacturing\VersionCost;
use Illuminate\Http\Request;
use App\Models\Inventory\RawProduct;

class FormulationVersionController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // TODO: Implement formulation version listing logic
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        // TODO: Implement create form logic if needed
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, $formulationId)
    {
        return $this->doDBTransaction(function () use ($request, $formulationId) {
            $validated = $request->validate([
                'version_type' => 'required|string|in:major,minor,patch',
                'change_summary' => 'required|string|max:255',
                'change_notes' => 'nullable|string|max:1000',
                'is_current' => 'nullable|boolean',
                'is_approved' => 'nullable|boolean',
                'ingredients' => 'required|array|min:1',
                'ingredients.*.raw_product_id' => 'required|exists:raw_products,id',
                'ingredients.*.quantity' => 'required|numeric|min:0.01',
                'ingredients.*.unit_id' => 'required|exists:units,id',
                'ingredients.*.subunit_id' => 'nullable|exists:units,id',
                'ingredients.*.unit_price' => 'sometimes|numeric|min:0',
                'ingredients.*.cost' => 'sometimes|numeric|min:0',
                'ingredients.*.total' => 'sometimes|numeric|min:0',
                'ingredients.*.sub_total' => 'sometimes|numeric|min:0',
                'cost_data' => 'required|array',
                'cost_data.material_cost' => 'required|numeric|min:0',
                'cost_data.labor_cost' => 'required|numeric|min:0',
                'cost_data.overhead_cost' => 'required|numeric|min:0',
                'cost_data.total_cost' => 'nullable|numeric|min:0',
                'cost_data.batch_size' => 'required|numeric|min:1',
                'cost_data.cost_per_unit' => 'nullable|numeric|min:0',
                'cost_data.cost_per_kg' => 'nullable|numeric|min:0',
                'cost_data.currency' => 'required|string|max:3',
                // Handle potential frontend typo where 'cost_data' is sent as 'cast_data'
                'cast_data' => 'sometimes|array',
                'cast_data.material_cost' => 'sometimes|numeric|min:0',
                'cast_data.labor_cost' => 'sometimes|numeric|min:0',
                'cast_data.overhead_cost' => 'sometimes|numeric|min:0',
                'cast_data.total_cost' => 'sometimes|numeric|min:0',
                'cast_data.batch_size' => 'sometimes|numeric|min:1',
                'cast_data.cost_per_unit' => 'nullable|numeric|min:0',
                'cast_data.cost_per_kg' => 'nullable|numeric|min:0',
                'cast_data.currency' => 'sometimes|string|max:3'
            ]);

            $formulation = Formulation::findOrFail($formulationId);

            // Handle potential frontend typo: normalize 'cast_data' to 'cost_data'
            if (isset($validated['cast_data']) && !isset($validated['cost_data'])) {
                $validated['cost_data'] = $validated['cast_data'];
                unset($validated['cast_data']);
            }

            // Generate next version number based on type
            $nextVersionNumber = $this->generateNextVersionNumber($formulation, $validated['version_type']);

            // Validate version data
            $this->validateVersionData($formulation->id, $nextVersionNumber);

            // Validate ingredients data
            $this->validateIngredientsData($validated['ingredients']);

            // Calculate total_cost if not provided
            if (!isset($validated['cost_data']['total_cost']) || $validated['cost_data']['total_cost'] === null) {
                $validated['cost_data']['total_cost'] = $validated['cost_data']['material_cost'] + 
                                                       $validated['cost_data']['labor_cost'] + 
                                                       $validated['cost_data']['overhead_cost'];
            }

            // Determine if this version should be marked as current
            $isCurrent = $validated['is_current'] ?? false;
            $isApproved = $validated['is_approved'] ?? false;

            // If marking as current, set all other versions to is_current = false
            if ($isCurrent) {
                FormulationVersion::where('formulation_id', $formulation->id)
                    ->update(['is_current' => false]);
            }

            // Create new version
            $version = FormulationVersion::create([
                'formulation_id' => $formulation->id,
                'version_number' => $nextVersionNumber,
                'version_type' => $validated['version_type'],
                'is_current' => $isCurrent,
                'is_approved' => $isApproved,
                'change_summary' => $validated['change_summary'],
                'change_notes' => $validated['change_notes'],
                'created_by' => auth()->id(),
                'company_id' => $formulation->company_id,
                'branch_id' => $formulation->branch_id
            ]);

            // Create version ingredients
            foreach ($validated['ingredients'] as $ingredientData) {
                VersionIngredient::create([
                    'version_id' => $version->id,
                    'formulation_id' => $formulation->id,
                    'raw_product_id' => $ingredientData['raw_product_id'],
                    'quantity' => $ingredientData['quantity'],
                    'unit_id' => $ingredientData['unit_id'],
                    'subunit_id' => $ingredientData['subunit_id'] ?? null,
                    'cost' => $ingredientData['unit_price'] ?? $ingredientData['cost'] ?? 0,
                    'total' => $ingredientData['total'] ?? $ingredientData['sub_total'] ?? 0,
                    'is_active' => true,
                    'created_by' => auth()->id(),
                    'company_id' => $formulation->company_id,
                    'branch_id' => $formulation->branch_id
                ]);
            }

            // Create version cost record
            VersionCost::create([
                'version_id' => $version->id,
                'formulation_id' => $formulation->id,
                'material_cost' => $validated['cost_data']['material_cost'],
                'labor_cost' => $validated['cost_data']['labor_cost'],
                'overhead_cost' => $validated['cost_data']['overhead_cost'],
                'total_cost' => $validated['cost_data']['total_cost'],
                'batch_size' => $validated['cost_data']['batch_size'],
                'cost_per_unit' => $validated['cost_data']['cost_per_unit'] ?? $validated['cost_data']['cost_per_kg'] ?? 0,
                'currency' => $validated['cost_data']['currency'],
                'created_by' => auth()->id(),
                'company_id' => $formulation->company_id,
                'branch_id' => $formulation->branch_id
            ]);

            // Update formulation's current_version_id if this version is marked as current
            if ($isCurrent) {
                $formulation->update([
                    'current_version_id' => $version->id,
                    'updated_by' => auth()->id()
                ]);
            }

            // Load relationships for response
            $version->load([
                'ingredients.rawProduct',
                'ingredients.unit',
                'ingredients.subunit',
                'cost',
                'creator:id,name,email'
            ]);

            return [
                'message' => 'Formulation version created successfully',
                'version' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'change_summary' => $version->change_summary,
                    'change_notes' => $version->change_notes,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                    'creator' => $version->creator,
                    'ingredients_count' => $version->ingredients->count(),
                    'total_cost' => $version->cost->total_cost ?? 0
                ]
            ];
        }, 'Formulation version created successfully', 'Failed to create formulation version');
    }

    /**
     * Display the specified resource.
     */
    public function show($formulationId, $versionId)
    {
        return $this->doDBTransaction(function () use ($formulationId, $versionId) {
            $formulation = Formulation::findOrFail($formulationId);
            $version = FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', $versionId)
                ->with([
                    'ingredients.rawProduct:id,name,code,description',
                    'ingredients.unit:id,name,symbol',
                    'ingredients.subunit:id,name,symbol',
                    'cost',
                    'creator:id,name,email',
                    'approver:id,name,email',
                    'formulation:id,formula_code,formula_name'
                ])
                ->firstOrFail();

            $ingredients = $version->ingredients->map(function ($ingredient) {
                return [
                    'id' => $ingredient->id,
                    'raw_product_id' => $ingredient->raw_product_id,
                    'raw_product' => [
                        'id' => $ingredient->rawProduct->id,
                        'name' => $ingredient->rawProduct->name,
                        'code' => $ingredient->rawProduct->code,
                        'description' => $ingredient->rawProduct->description
                    ],
                    'quantity' => $ingredient->quantity,
                    'unit_id' => $ingredient->unit_id,
                    'unit' => [
                        'id' => $ingredient->unit->id,
                        'name' => $ingredient->unit->name,
                        'symbol' => $ingredient->unit->symbol
                    ],
                    'subunit_id' => $ingredient->subunit_id,
                    'subunit' => $ingredient->subunit ? [
                        'id' => $ingredient->subunit->id,
                        'name' => $ingredient->subunit->name,
                        'symbol' => $ingredient->subunit->symbol
                    ] : null,
                    'unit_cost' => $ingredient->cost,
                    'line_cost' => $ingredient->total,
                    'is_active' => $ingredient->is_active
                ];
            });

            return [
                'message' => 'Version details retrieved successfully',
                'version' => [
                    'id' => $version->id,
                    'formulation_id' => $version->formulation_id,
                    'formulation' => [
                        'id' => $version->formulation->id,
                        'formula_code' => $version->formulation->formula_code,
                        'formula_name' => $version->formulation->formula_name
                    ],
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'change_summary' => $version->change_summary,
                    'change_notes' => $version->change_notes,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                    'approved_at' => $version->approved_at?->format('Y-m-d H:i:s'),
                    'creator' => $version->creator,
                    'approver' => $version->approver,
                    'cost_data' => [
                        'material_cost' => $version->cost->material_cost ?? 0,
                        'labor_cost' => $version->cost->labor_cost ?? 0,
                        'overhead_cost' => $version->cost->overhead_cost ?? 0,
                        'total_cost' => $version->cost->total_cost ?? 0,
                        'batch_size' => $version->cost->batch_size ?? 0,
                        'cost_per_unit' => $version->cost->cost_per_unit ?? 0,
                        'currency' => $version->cost->currency ?? 'USD'
                    ],
                    'ingredients' => $ingredients,
                    'ingredients_count' => $ingredients->count()
                ]
            ];
        }, 'Version details retrieved successfully', 'Failed to retrieve version details');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FormulationVersion $version)
    {
        // TODO: Implement formulation version edit logic
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $formulationId, $versionId)
    {
        return $this->doDBTransaction(function () use ($request, $formulationId, $versionId) {
            $validated = $request->validate([
                'change_summary' => 'sometimes|required|string|max:255',
                'change_notes' => 'nullable|string|max:1000',
                'ingredients' => 'sometimes|required|array|min:1',
                'ingredients.*.id' => 'nullable|exists:version_ingredients,id',
                'ingredients.*.raw_product_id' => 'required|exists:raw_products,id',
                'ingredients.*.quantity' => 'required|numeric|min:0.01',
                'ingredients.*.unit_id' => 'required|exists:units,id',
                'ingredients.*.subunit_id' => 'nullable|exists:units,id',
                'ingredients.*.unit_cost' => 'required|numeric|min:0',
                'ingredients.*.line_cost' => 'required|numeric|min:0',
                'cost_data' => 'sometimes|required|array',
                'cost_data.material_cost' => 'required|numeric|min:0',
                'cost_data.labor_cost' => 'required|numeric|min:0',
                'cost_data.overhead_cost' => 'required|numeric|min:0',
                'cost_data.total_cost' => 'required|numeric|min:0',
                'cost_data.batch_size' => 'required|numeric|min:1',
                'cost_data.cost_per_unit' => 'required|numeric|min:0',
                'cost_data.currency' => 'required|string|max:3',
                // Handle potential frontend typo where 'cost_data' is sent as 'cast_data'
                'cast_data' => 'sometimes|array',
                'cast_data.material_cost' => 'sometimes|numeric|min:0',
                'cast_data.labor_cost' => 'sometimes|numeric|min:0',
                'cast_data.overhead_cost' => 'sometimes|numeric|min:0',
                'cast_data.total_cost' => 'sometimes|numeric|min:0',
                'cast_data.batch_size' => 'sometimes|numeric|min:1',
                'cast_data.cost_per_unit' => 'sometimes|numeric|min:0',
                'cast_data.currency' => 'sometimes|string|max:3'
            ]);

            $formulation = Formulation::findOrFail($formulationId);
            $version = FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', $versionId)
                ->firstOrFail();

            // Handle potential frontend typo: normalize 'cast_data' to 'cost_data'
            if (isset($validated['cast_data']) && !isset($validated['cost_data'])) {
                $validated['cost_data'] = $validated['cast_data'];
                unset($validated['cast_data']);
            }

            // Check if version is approved (approved versions cannot be modified)
            if ($version->is_approved) {
                return $this->sendError('Cannot update approved version', [], 400);
            }

            // Update version basic info
            if (isset($validated['change_summary']) || isset($validated['change_notes'])) {
                $version->update([
                    'change_summary' => $validated['change_summary'] ?? $version->change_summary,
                    'change_notes' => $validated['change_notes'] ?? $version->change_notes,
                    'updated_by' => auth()->id()
                ]);
            }

            // Update ingredients if provided
            if (isset($validated['ingredients'])) {
                // Get existing ingredient IDs
                $existingIngredientIds = $version->ingredients->pluck('id')->toArray();
                $updatedIngredientIds = [];

                foreach ($validated['ingredients'] as $ingredientData) {
                    if (isset($ingredientData['id']) && in_array($ingredientData['id'], $existingIngredientIds)) {
                        // Update existing ingredient
                        $ingredient = VersionIngredient::find($ingredientData['id']);
                        $ingredient->update([
                            'raw_product_id' => $ingredientData['raw_product_id'],
                            'quantity' => $ingredientData['quantity'],
                            'unit_id' => $ingredientData['unit_id'],
                            'subunit_id' => $ingredientData['subunit_id'] ?? null,
                            'cost' => $ingredientData['unit_cost'],
                            'total' => $ingredientData['line_cost'],
                            'updated_by' => auth()->id()
                        ]);
                        $updatedIngredientIds[] = $ingredientData['id'];
                    } else {
                        // Create new ingredient
                        $newIngredient = VersionIngredient::create([
                            'version_id' => $version->id,
                            'formulation_id' => $formulation->id,
                            'raw_product_id' => $ingredientData['raw_product_id'],
                            'quantity' => $ingredientData['quantity'],
                            'unit_id' => $ingredientData['unit_id'],
                            'subunit_id' => $ingredientData['subunit_id'] ?? null,
                            'cost' => $ingredientData['unit_cost'],
                            'total' => $ingredientData['line_cost'],
                            'is_active' => true,
                            'created_by' => auth()->id(),
                            'company_id' => $formulation->company_id,
                            'branch_id' => $formulation->branch_id
                        ]);
                        $updatedIngredientIds[] = $newIngredient->id;
                    }
                }

                // Delete ingredients that are no longer in the update
                $ingredientsToDelete = array_diff($existingIngredientIds, $updatedIngredientIds);
                if (!empty($ingredientsToDelete)) {
                    VersionIngredient::whereIn('id', $ingredientsToDelete)->delete();
                }
            }

            // Update cost data if provided
            if (isset($validated['cost_data'])) {
                $version->cost()->updateOrCreate(
                    ['version_id' => $version->id],
                    [
                        'formulation_id' => $formulation->id,
                        'material_cost' => $validated['cost_data']['material_cost'],
                        'labor_cost' => $validated['cost_data']['labor_cost'],
                        'overhead_cost' => $validated['cost_data']['overhead_cost'],
                        'total_cost' => $validated['cost_data']['total_cost'],
                        'batch_size' => $validated['cost_data']['batch_size'],
                        'cost_per_unit' => $validated['cost_data']['cost_per_unit'],
                        'currency' => $validated['cost_data']['currency'],
                        'updated_by' => auth()->id(),
                        'company_id' => $formulation->company_id,
                        'branch_id' => $formulation->branch_id
                    ]
                );
            }

            // Load updated relationships
            $version->load([
                'ingredients.rawProduct',
                'ingredients.unit',
                'ingredients.subunit',
                'cost',
                'creator:id,name,email'
            ]);

            return [
                'message' => 'Version updated successfully',
                'version' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'change_summary' => $version->change_summary,
                    'change_notes' => $version->change_notes,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'updated_at' => $version->updated_at->format('Y-m-d H:i:s'),
                    'creator' => $version->creator,
                    'ingredients_count' => $version->ingredients->count(),
                    'total_cost' => $version->cost->total_cost ?? 0
                ]
            ];
        }, 'Version updated successfully', 'Failed to update version');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($formulationId, $versionId)
    {
        return $this->doDBTransaction(function () use ($formulationId, $versionId) {
            $formulation = Formulation::findOrFail($formulationId);
            $version = FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', $versionId)
                ->firstOrFail();

            // Check if version is current (current versions cannot be deleted)
            if ($version->is_current) {
                return $this->sendError('Cannot delete current version', [], 400);
            }

            // Check if version is approved (approved versions cannot be deleted)
            if ($version->is_approved) {
                return $this->sendError('Cannot delete approved version', [], 400);
            }

            // Delete related ingredients
            $version->ingredients()->delete();

            // Delete related cost data
            $version->cost()->delete();

            // Delete the version
            $version->delete();

            return [
                'message' => 'Version deleted successfully',
                'deleted_version' => [
                    'id' => $versionId,
                    'version_number' => $version->version_number,
                    'formulation_id' => $formulationId
                ]
            ];
        }, 'Version deleted successfully', 'Failed to delete version');
    }

    /**
     * Get versions by formulation.
     */
    public function getVersionsByFormulation($formulationId)
    {
        return $this->doDBTransaction(function () use ($formulationId) {
            $formulation = Formulation::findOrFail($formulationId);
            
            $versions = $formulation->versions()
                ->with([
                    'ingredients.rawProduct:id,name,code',
                    'ingredients.unit:id,name,symbol',
                    'ingredients.subunit:id,name,symbol',
                    'cost',
                    'creator:id,name,email',
                    'approver:id,name,email'
                ])
                ->orderBy('version_number', 'desc')
                ->get()
                ->map(function ($version) {
                    return [
                        'id' => $version->id,
                        'version_number' => $version->version_number,
                        'version_type' => $version->version_type,
                        'change_summary' => $version->change_summary,
                        'change_notes' => $version->change_notes,
                        'is_current' => $version->is_current,
                        'is_approved' => $version->is_approved,
                        'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                        'approved_at' => $version->approved_at?->format('Y-m-d H:i:s'),
                        'creator' => $version->creator,
                        'approver' => $version->approver,
                        'ingredients_count' => $version->ingredients->count(),
                        'total_cost' => $version->cost->total_cost ?? 0,
                        'material_cost' => $version->cost->material_cost ?? 0,
                        'labor_cost' => $version->cost->labor_cost ?? 0,
                        'overhead_cost' => $version->cost->overhead_cost ?? 0,
                        'batch_size' => $version->cost->batch_size ?? 0,
                        'cost_per_unit' => $version->cost->cost_per_unit ?? 0,
                        'currency' => $version->cost->currency ?? 'USD'
                    ];
                });

            return [
                'message' => 'Versions retrieved successfully',
                'formulation' => [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'current_version_id' => $formulation->current_version_id
                ],
                'versions' => $versions,
                'total_versions' => $versions->count()
            ];
        }, 'Versions retrieved successfully', 'Failed to retrieve versions');
    }

    /**
     * Set current version.
     */
    public function setCurrentVersion($formulationId, $versionId)
    {
        return $this->doDBTransaction(function () use ($formulationId, $versionId) {
            $formulation = Formulation::findOrFail($formulationId);
            $version = FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', $versionId)
                ->firstOrFail();

            // Check if version is approved (only approved versions can be set as current)
            // if (!$version->is_approved) {
            //     return $this->sendError('Only approved versions can be set as current', [], 400);
            // }

            // Remove current status from all other versions of this formulation
            FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', '!=', $versionId)
                ->update(['is_current' => false]);

            // Set this version as current
            $version->update([
                'is_current' => true,
                'updated_by' => auth()->id()
            ]);

            // Update formulation's current_version_id
            $formulation->update([
                'current_version_id' => $versionId,
                'updated_by' => auth()->id()
            ]);

            // Load relationships for response
            $version->load([
                'ingredients.rawProduct:id,name,code',
                'cost',
                'creator:id,name,email'
            ]);

            return [
                'message' => 'Version set as current successfully',
                'version' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'change_summary' => $version->change_summary,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'updated_at' => $version->updated_at->format('Y-m-d H:i:s'),
                    'creator' => $version->creator,
                    'ingredients_count' => $version->ingredients->count(),
                    'total_cost' => $version->cost->total_cost ?? 0
                ],
                'formulation' => [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'current_version_id' => $formulation->current_version_id
                ]
            ];
        }, 'Version set as current successfully', 'Failed to set version as current');
    }

    /**
     * Mark a version as current (simplified endpoint for frontend).
     * 
     * @param int $versionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAsCurrent($versionId)
    {
        return $this->doDBTransaction(function () use ($versionId) {
            // Find the version
            $version = FormulationVersion::findOrFail($versionId);
            $formulationId = $version->formulation_id;
            
            // Get the formulation
            $formulation = Formulation::findOrFail($formulationId);

            // Check if version is approved (only approved versions can be set as current)
            // if (!$version->is_approved) {
            //     return $this->sendError('Only approved versions can be set as current', [], 400);
            // }

            // Check if already current
            if ($version->is_current) {
                return $this->sendError('This version is already set as current', [], 400);
            }

            // Remove current status from all other versions of this formulation
            FormulationVersion::where('formulation_id', $formulationId)
                ->where('id', '!=', $versionId)
                ->update(['is_current' => false]);

            // Set this version as current
            $version->update([
                'is_current' => true,
                'updated_by' => auth()->id()
            ]);

            // Update formulation's current_version_id
            $formulation->update([
                'current_version_id' => $versionId,
                'updated_by' => auth()->id()
            ]);

            return [
                'message' => 'Version marked as current successfully',
                'data' => [
                    'version_id' => $version->id,
                    'formulation_id' => $formulationId,
                    'version_number' => $version->version_number,
                    'is_current' => true
                ]
            ];
        }, 'Version marked as current successfully', 'Failed to mark version as current');
    }

    /**
     * Compare two formulation versions.
     */
    public function compareVersions(FormulationVersion $fromVersion, FormulationVersion $toVersion)
    {
        // TODO: Implement version comparison logic
    }

    /**
     * Duplicate a formulation version.
     */
    public function duplicateVersion(FormulationVersion $version)
    {
        // TODO: Implement version duplication logic
    }

    /**
     * Get version history for formulation.
     */
    public function getVersionHistory(Formulation $formulation)
    {
        // TODO: Implement version history logic
    }

    /**
     * Generate next version number based on version type.
     */
    private function generateNextVersionNumber(Formulation $formulation, string $versionType): string
    {
        $latestVersion = $formulation->versions()
            ->orderBy('version_number', 'desc')
            ->first();

        if (!$latestVersion) {
            return '1.0.0';
        }

        $versionParts = explode('.', $latestVersion->version_number);
        $major = (int)($versionParts[0] ?? 1);
        $minor = (int)($versionParts[1] ?? 0);
        $patch = (int)($versionParts[2] ?? 0);

        switch ($versionType) {
            case 'major':
                $major++;
                $minor = 0;
                $patch = 0;
                break;
            case 'minor':
                $minor++;
                $patch = 0;
                break;
            case 'patch':
                $patch++;
                break;
        }

        return "{$major}.{$minor}.{$patch}";
    }

    /**
     * Validate version data to prevent duplicates and ensure integrity.
     */
    private function validateVersionData($formulationId, $versionNumber, $excludeVersionId = null)
    {
        // Check for duplicate version numbers
        $query = FormulationVersion::where('formulation_id', $formulationId)
            ->where('version_number', $versionNumber);
        
        if ($excludeVersionId) {
            $query->where('id', '!=', $excludeVersionId);
        }
        
        if ($query->exists()) {
            throw new \Exception("Version number {$versionNumber} already exists for this formulation");
        }
        
        return true;
    }

    /**
     * Validate ingredients data for consistency.
     */
    private function validateIngredientsData($ingredients)
    {
        $rawProductIds = collect($ingredients)->pluck('raw_product_id')->toArray();
        
        // Check for duplicate raw products in the same version
        if (count($rawProductIds) !== count(array_unique($rawProductIds))) {
            throw new \Exception('Duplicate raw products are not allowed in the same version');
        }
        
        // Validate that all raw products exist and are active
        $existingProducts = RawProduct::whereIn('id', $rawProductIds)
            ->where('is_active', true)
            ->pluck('id')
            ->toArray();
        
        $missingProducts = array_diff($rawProductIds, $existingProducts);
        if (!empty($missingProducts)) {
            throw new \Exception('Some raw products are invalid or inactive: ' . implode(', ', $missingProducts));
        }
        
        return true;
    }

    /**
     * Calculate total cost from ingredients.
     */
    private function calculateTotalCostFromIngredients($ingredients)
    {
        return collect($ingredients)->sum('total');
    }

    /**
     * Get ingredients for a specific version.
     * 
     * @param int $versionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getVersionIngredients($versionId)
    {
        return $this->doDBTransaction(function () use ($versionId) {
            // Find the version with relationships
            $version = FormulationVersion::with([
                'formulation:id,formula_code,formula_name',
                'cost'
            ])->findOrFail($versionId);

            // Get ingredients with all necessary relationships
            $ingredients = VersionIngredient::where('version_id', $versionId)
                ->where('is_active', true)
                ->with([
                    'rawProduct:id,title,item_code',
                    'unit:id,name,short_name',
                    'subunit:id,name,short_name'
                ])
                ->orderBy('id', 'asc')
                ->get();

            // Format the response to match frontend expectations
            $formattedIngredients = $ingredients->map(function ($ingredient) use ($version) {
                // Get material details
                $material = $ingredient->rawProduct;
                $materialName = $material->title ?? 'Unknown Material';
                $materialSku = $material->item_code ?? 'N/A';

                // Get formulation data
                $quantity = number_format((float)$ingredient->quantity, 4, '.', '');
                $unitSymbol = $ingredient->unit->short_name ?? $ingredient->unit->name ?? '';
                $percentage = $ingredient->percentage ? number_format((float)$ingredient->percentage, 2, '.', '') : null;
                
                // Get subunit information
                $subunitId = $ingredient->subunit_id;
                $subunit = null;
                if ($ingredient->subunit) {
                    $subunit = [
                        'id' => $ingredient->subunit->id,
                        'name' => $ingredient->subunit->name,
                        'symbol' => $ingredient->subunit->short_name ?? $ingredient->subunit->name
                    ];
                }

                // Get cost data
                $unitCost = (float)str_replace(',', '', $ingredient->cost);
                $lineCost = (float)str_replace(',', '', $ingredient->total);

                // Check if there's cost optimization data available
                $hasOptimization = false;
                $optimizedCost = null;
                
                // You can add optimization logic here if needed
                // For now, we'll use the current cost as both current and optimized

                return [
                    'id' => $ingredient->id,
                    'material' => [
                        'id' => $material->id,
                        'name' => $materialName,
                        'sku' => $materialSku
                    ],
                    'formulation_data' => [
                        'quantity' => $quantity,
                        'unit' => $unitSymbol,
                        'subunit_id' => $subunitId,
                        'subunit' => $subunit,
                        'percentage' => $percentage
                    ],
                    'cost_data' => [
                        'current_cost' => round($lineCost, 2),
                        'optimized_cost' => $optimizedCost ?? round($lineCost, 2),
                        'has_optimization' => $hasOptimization,
                        'unit_cost' => round($unitCost, 2)
                    ]
                ];
            });

            return [
                'message' => 'Version ingredients retrieved successfully',
                'data' => $formattedIngredients->values()->toArray(),
                'version_info' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'formulation' => [
                        'id' => $version->formulation->id,
                        'code' => $version->formulation->formula_code,
                        'name' => $version->formulation->formula_name
                    ],
                    'total_cost' => $version->cost ? round((float)$version->cost->total_cost, 2) : 0,
                    'material_cost' => $version->cost ? round((float)$version->cost->material_cost, 2) : 0
                ]
            ];
        }, 'Version ingredients retrieved successfully', 'Failed to retrieve version ingredients');
    }
}