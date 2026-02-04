<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\PipelineStage;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PipelineStageController extends BaseAPIController
{
    /**
     * Display a listing of the resource with optional pipeline filter.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {
            $stages = PipelineStage::with('pipeline')
                ->when($request->has('pipeline_id') || $request->has('pipelineId'), function ($query) use ($request) {
                    $pipelineId = $request->get('pipeline_id') ?? $request->get('pipelineId');
                    return $query->where('pipeline_id', $pipelineId);
                })
                ->orderBy('pipeline_id')
                ->orderBy('order')
                ->get()
                ->map(function ($stage) {
                    // Determine if stage creates inventory and what type
                    $createsInventory = false;
                    $inventoryType = null;
                    
                    if ($stage->is_produced_good_stage) {
                        $createsInventory = true;
                        $inventoryType = 'produced_good';
                    } elseif ($stage->is_filling_stage) {
                        $createsInventory = true;
                        $inventoryType = 'finished_good';
                    } elseif ($stage->is_final_stage) {
                        $createsInventory = true;
                        $inventoryType = 'finished_good';
                    }
                    
                    return [
                        'id' => $stage->id,
                        'name' => $stage->name,
                        'order' => $stage->order,
                        'pipeline_id' => $stage->pipeline_id,
                        'probability' => $stage->probability,
                        'default_follow_up_days' => $stage->default_follow_up_days,
                        'is_follow_up_required' => $stage->is_follow_up_required,
                        'max_days_in_stage' => $stage->max_days_in_stage,
                        'hours' => $stage->hours,
                        'minutes' => $stage->minutes,
                        'is_produced_good_stage' => $stage->is_produced_good_stage,
                        'is_final_stage' => $stage->is_final_stage,
                        'is_filling_stage' => $stage->is_filling_stage,
                        'creates_inventory' => $createsInventory,
                        'inventory_type' => $inventoryType,
                        'pipeline' => $stage->pipeline,
                        'created_at' => $stage->created_at,
                        'updated_at' => $stage->updated_at,
                    ];
                });

            return $stages;
        }, 'Pipeline stages retrieved successfully', 'Failed to retrieve pipeline stages');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'order' => 'required|integer|min:0',
                'pipeline_id' => 'required|exists:pipelines,id',
                'probability' => 'required|numeric|min:0|max:100',
                'default_follow_up_days' => 'nullable|integer|min:0',
                'is_follow_up_required' => 'boolean',
                'max_days_in_stage' => 'nullable|integer|min:0',
                'hours' => 'nullable|integer|min:0',
                'minutes' => 'nullable|integer|min:0|max:59',
                'is_produced_good_stage' => 'boolean',
                'is_final_stage' => 'boolean',
                'is_filling_stage' => 'boolean',
                'force_update' => 'nullable|boolean' // Allow force update of produced good stage and filling stage
            ]);

            $forceUpdate = $validated['force_update'] ?? false;

            // Validate is_produced_good_stage constraint
            if ($validated['is_produced_good_stage'] ?? false) {
                $existingProducedGoodStage = PipelineStage::where('pipeline_id', $validated['pipeline_id'])
                    ->where('is_produced_good_stage', true)
                    ->first();

                if ($existingProducedGoodStage) {
                    // If force_update is true, unmark the existing stage
                    if ($forceUpdate) {
                        $existingProducedGoodStage->update([
                            'is_produced_good_stage' => false
                        ]);
                    } else {
                        // Otherwise, throw validation exception
                        throw new \Exception("Only one stage per pipeline can be marked as produced good stage. Stage '{$existingProducedGoodStage->name}' (ID: {$existingProducedGoodStage->id}) is already marked.");
                    }
                }
            }

            // Validate is_filling_stage constraint
            if ($validated['is_filling_stage'] ?? false) {
                $existingFillingStage = PipelineStage::where('pipeline_id', $validated['pipeline_id'])
                    ->where('is_filling_stage', true)
                    ->first();

                if ($existingFillingStage) {
                    // If force_update is true, unmark the existing stage
                    if ($forceUpdate) {
                        $existingFillingStage->update([
                            'is_filling_stage' => false
                        ]);
                    } else {
                        // Otherwise, throw validation exception
                        throw new \Exception("Only one stage per pipeline can be marked as filling stage. Stage '{$existingFillingStage->name}' (ID: {$existingFillingStage->id}) is already marked.");
                    }
                }
            }

            // Remove force_update from validated data before creating
            unset($validated['force_update']);

            $stage = PipelineStage::create($validated);
            $stage->load('pipeline');

            return $stage;
        }, 'Pipeline stage created successfully', 'Failed to create pipeline stage');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $stage = PipelineStage::with('pipeline')->findOrFail($id);
            return $stage;
        }, 'Pipeline stage retrieved successfully', 'Failed to retrieve pipeline stage');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request, $id) {
            $stage = PipelineStage::findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'order' => 'required|integer|min:0',
                'pipeline_id' => 'required|exists:pipelines,id',
                'probability' => 'required|numeric|min:0|max:100',
                'default_follow_up_days' => 'nullable|integer|min:0',
                'is_follow_up_required' => 'boolean',
                'max_days_in_stage' => 'nullable|integer|min:0',
                'hours' => 'nullable|integer|min:0',
                'minutes' => 'nullable|integer|min:0|max:59',
                'is_produced_good_stage' => 'boolean',
                'is_final_stage' => 'boolean',
                'is_filling_stage' => 'boolean',
                'force_update' => 'nullable|boolean' // Allow force update of produced good stage and filling stage
            ]);

            $forceUpdate = $validated['force_update'] ?? false;

            // Validate is_produced_good_stage constraint
            if ($validated['is_produced_good_stage'] ?? false) {
                $existingProducedGoodStage = PipelineStage::where('pipeline_id', $validated['pipeline_id'])
                    ->where('is_produced_good_stage', true)
                    ->where('id', '!=', $id) // Exclude current stage
                    ->first();

                if ($existingProducedGoodStage) {
                    // If force_update is true, unmark the existing stage
                    if ($forceUpdate) {
                        $existingProducedGoodStage->update([
                            'is_produced_good_stage' => false
                        ]);
                    } else {
                        // Otherwise, throw validation exception
                        throw new \Exception("Only one stage per pipeline can be marked as produced good stage. Stage '{$existingProducedGoodStage->name}' (ID: {$existingProducedGoodStage->id}) is already marked.");
                    }
                }
            }

            // Validate is_filling_stage constraint
            if ($validated['is_filling_stage'] ?? false) {
                $existingFillingStage = PipelineStage::where('pipeline_id', $validated['pipeline_id'])
                    ->where('is_filling_stage', true)
                    ->where('id', '!=', $id) // Exclude current stage
                    ->first();

                if ($existingFillingStage) {
                    // If force_update is true, unmark the existing stage
                    if ($forceUpdate) {
                        $existingFillingStage->update([
                            'is_filling_stage' => false
                        ]);
                    } else {
                        // Otherwise, throw validation exception
                        throw new \Exception("Only one stage per pipeline can be marked as filling stage. Stage '{$existingFillingStage->name}' (ID: {$existingFillingStage->id}) is already marked.");
                    }
                }
            }

            // Remove force_update from validated data before updating
            unset($validated['force_update']);

            $stage->update($validated);
            $stage->load('pipeline');

            return $stage;
        }, 'Pipeline stage updated successfully', 'Failed to update pipeline stage');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $stage = PipelineStage::findOrFail($id);
            $stage->delete();

            return ['message' => 'Pipeline stage deleted successfully'];
        }, 'Pipeline stage deleted successfully', 'Failed to delete pipeline stage');
    }
}
