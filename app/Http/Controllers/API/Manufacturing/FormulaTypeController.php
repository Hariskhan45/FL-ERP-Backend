<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\FormulaType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class FormulaTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     * GET /api/formula-types
     */
    public function index(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {
            $query = FormulaType::query();

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            } else {
                // Default to active only
                $query->active();
            }

            // Search by name
            if ($request->filled('search')) {
                $query->searchByName($request->search);
            }

            // Load relationships
            $query->with(['creator:id,name,email', 'updater:id,name,email']);

            // Order by name
            $query->orderBy('name', 'asc');

            $formulaTypes = $query->get();

            return $formulaTypes->map(function ($formulaType) {
                return [
                    'id' => $formulaType->id,
                    'name' => $formulaType->name,
                    'description' => $formulaType->description,
                    'is_active' => $formulaType->is_active,
                    'created_at' => $formulaType->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $formulaType->updated_at->format('Y-m-d H:i:s'),
                    'created_by' => $formulaType->creator ? [
                        'id' => $formulaType->creator->id,
                        'name' => $formulaType->creator->name,
                        'email' => $formulaType->creator->email
                    ] : null,
                    'updated_by' => $formulaType->updater ? [
                        'id' => $formulaType->updater->id,
                        'name' => $formulaType->updater->name,
                        'email' => $formulaType->updater->email
                    ] : null
                ];
            });
        }, 'Formula types retrieved successfully', 'Failed to retrieve formula types');
    }

    /**
     * Store a newly created resource in storage.
     * POST /api/formulas/formulations/formula-types
     */
    public function store(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {
            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:formula_types,name',
                'description' => 'nullable|string',
                'is_active' => 'sometimes|boolean'
            ]);

            $formulaType = FormulaType::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'] ?? true
            ]);

            // Load relationships for response
            $formulaType->load(['creator:id,name,email']);

            return [
                'id' => $formulaType->id,
                'name' => $formulaType->name,
                'description' => $formulaType->description,
                'is_active' => $formulaType->is_active,
                'created_at' => $formulaType->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $formulaType->updated_at->format('Y-m-d H:i:s'),
                'created_by' => $formulaType->creator ? [
                    'id' => $formulaType->creator->id,
                    'name' => $formulaType->creator->name,
                    'email' => $formulaType->creator->email
                ] : null
            ];
        }, 'Formula type created successfully', 'Failed to create formula type');
    }

    /**
     * Display the specified resource.
     * GET /api/formulas/formulations/formula-types/{id}
     */
    public function show($id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $formulaType = FormulaType::with([
                'creator:id,name,email',
                'updater:id,name,email',
                'formulations' => function ($query) {
                    $query->select('id', 'formula_name', 'formula_code', 'formula_type_id')
                          ->where('is_active', true)
                          ->orderBy('formula_name');
                }
            ])->findOrFail($id);

            return [
                'id' => $formulaType->id,
                'name' => $formulaType->name,
                'description' => $formulaType->description,
                'is_active' => $formulaType->is_active,
                'created_at' => $formulaType->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $formulaType->updated_at->format('Y-m-d H:i:s'),
                'created_by' => $formulaType->creator ? [
                    'id' => $formulaType->creator->id,
                    'name' => $formulaType->creator->name,
                    'email' => $formulaType->creator->email
                ] : null,
                'updated_by' => $formulaType->updater ? [
                    'id' => $formulaType->updater->id,
                    'name' => $formulaType->updater->name,
                    'email' => $formulaType->updater->email
                ] : null,
                'formulations_count' => $formulaType->formulations->count(),
                'formulations' => $formulaType->formulations->map(function ($formulation) {
                    return [
                        'id' => $formulation->id,
                        'formula_name' => $formulation->formula_name,
                        'formula_code' => $formulation->formula_code
                    ];
                })
            ];
        }, 'Formula type details retrieved successfully', 'Failed to retrieve formula type details');
    }

    /**
     * Update the specified resource in storage.
     * PUT /api/formulas/formulations/formula-types/{id}
     */
    public function update(Request $request, $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request, $id) {
            $formulaType = FormulaType::findOrFail($id);

            $validated = $request->validate([
                'name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('formula_types', 'name')->ignore($formulaType->id)
                ],
                'description' => 'sometimes|nullable|string',
                'is_active' => 'sometimes|boolean'
            ]);

            $formulaType->update($validated);

            // Load relationships for response
            $formulaType->load(['creator:id,name,email', 'updater:id,name,email']);

            return [
                'id' => $formulaType->id,
                'name' => $formulaType->name,
                'description' => $formulaType->description,
                'is_active' => $formulaType->is_active,
                'created_at' => $formulaType->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $formulaType->updated_at->format('Y-m-d H:i:s'),
                'created_by' => $formulaType->creator ? [
                    'id' => $formulaType->creator->id,
                    'name' => $formulaType->creator->name,
                    'email' => $formulaType->creator->email
                ] : null,
                'updated_by' => $formulaType->updater ? [
                    'id' => $formulaType->updater->id,
                    'name' => $formulaType->updater->name,
                    'email' => $formulaType->updater->email
                ] : null
            ];
        }, 'Formula type updated successfully', 'Failed to update formula type');
    }

    /**
     * Remove the specified resource from storage.
     * DELETE /api/formulas/formulations/formula-types/{id}
     */
    public function destroy($id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $formulaType = FormulaType::findOrFail($id);

            // Check if formula type is being used by any formulations
            $formulationsCount = $formulaType->formulations()->count();
            
            if ($formulationsCount > 0) {
                // Soft delete by setting is_active to false instead of hard delete
                $formulaType->update(['is_active' => false]);
                $message = 'Formula type deactivated successfully (was being used by ' . $formulationsCount . ' formulation(s))';
            } else {
                // Hard delete if not being used
                $formulaType->delete();
                $message = 'Formula type deleted successfully';
            }

            return [
                'id' => $id,
                'message' => $message,
                'deleted_at' => now()->format('Y-m-d H:i:s')
            ];
        }, 'Formula type removed successfully', 'Failed to remove formula type');
    }
}