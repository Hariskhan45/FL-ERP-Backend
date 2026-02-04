<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class PipelineController extends BaseAPIController
{
    /**
     * Display a listing of the resource with pagination.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {

            $pipelines = Pipeline::with('stages')
                ->when($request->has('model'), function ($query) use ($request) {
                    return $query->byModel($request->get('model'));
                })
                ->when($request->has('status'), function ($query) use ($request) {
                    return $query->where('status', $request->get('status'));
                })
                ->get();

            return $pipelines;
        }, 'Pipelines retrieved successfully', 'Failed to retrieve pipelines');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request) {
            // Get the code from request, generate if not provided or if it already exists
            $providedCode = $request->input('code');

            if (empty($providedCode) || Pipeline::where('code', $providedCode)->exists()) {
                $code = $this->generateUniquePipelineCode();
            } else {
                $code = $providedCode;
            }

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'description' => 'nullable|string',
                'is_default' => 'boolean',
                'status' => ['required', Rule::in(['active', 'inactive', 'draft'])],
                'stages' => 'nullable|array',
                'stages.*.name' => 'required|string|max:255',
                'stages.*.description' => 'nullable|string',
                'stages.*.order' => 'required|integer|min:0',
                'stages.*.probability' => 'required|numeric|min:0|max:100',
                'stages.*.followUpDays' => 'nullable|integer|min:0',
                'stages.*.duration' => 'nullable|numeric|min:0',
                'stages.*.hours' => 'nullable|integer|min:0',
                'stages.*.minutes' => 'nullable|integer|min:0|max:59',
                'stages.*.followUpAction' => 'nullable|string|in:none,required,email,call,task,notification',
                'stages.*.is_filling_stage' => 'nullable|boolean',
                'stages.*.is_produced_good_stage' => 'nullable|boolean',
                'stages.*.is_final_stage' => 'nullable|boolean',
            ]);

            // Add the generated/validated code to the validated data
            $validated['code'] = $code;

            // Extract stages data before creating pipeline
            $stagesData = $validated['stages'] ?? [];
            unset($validated['stages']);

            $pipeline = Pipeline::create($validated);

            // Create stages if provided
            if (!empty($stagesData)) {
                foreach ($stagesData as $stageData) {
                    $pipeline->stages()->create([
                        'name' => $stageData['name'],
                        'description' => $stageData['description'] ?? null,
                        'order' => $stageData['order'],
                        'probability' => $stageData['probability'],
                        'default_follow_up_days' => $stageData['followUpDays'] ?? null,
                        'max_days_in_stage' => $stageData['duration'] ?? null,
                        'hours' => $stageData['hours'] ?? null,
                        'minutes' => $stageData['minutes'] ?? null,
                        'is_follow_up_required' => !empty($stageData['followUpDays']),
                        'is_filling_stage' => $stageData['is_filling_stage'] ?? false,
                        'is_produced_good_stage' => $stageData['is_produced_good_stage'] ?? false,
                        'is_final_stage' => $stageData['is_final_stage'] ?? false,
                    ]);
                }
            }

            $pipeline->load('stages');

            return $pipeline;
        }, 'Pipeline created successfully', 'Failed to create pipeline');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $pipeline = Pipeline::with('stages')->findOrFail($id);
            return $pipeline;
        }, 'Pipeline retrieved successfully', 'Failed to retrieve pipeline');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($request, $id) {
            $pipeline = Pipeline::findOrFail($id);

            $validated = $request->validate([
                'code' => ['required', 'string', Rule::unique('pipelines', 'code')->ignore($pipeline->id)],
                'name' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'description' => 'nullable|string',
                'is_default' => 'boolean',
                'status' => ['required', Rule::in(['active', 'inactive', 'draft'])],
                'stages' => 'nullable|array',
                'stages.*.name' => 'required|string|max:255',
                'stages.*.description' => 'nullable|string',
                'stages.*.duration' => 'nullable|numeric|min:0',
                'stages.*.hours' => 'nullable|integer|min:0',
                'stages.*.minutes' => 'nullable|integer|min:0|max:59',
                'stages.*.order' => 'nullable|integer|min:0',
                'stages.*.probability' => 'nullable|numeric|min:0|max:100',
                'stages.*.followUpDays' => 'nullable|integer|min:0',
                'stages.*.followUpAction' => 'nullable|string|in:none,required,email,call,task,notification'
            ]);

            // Update pipeline fields
            $pipeline->update([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'model' => $validated['model'],
                'description' => $validated['description'] ?? null,
                'is_default' => $validated['is_default'] ?? false,
                'status' => $validated['status']
            ]);

            // Handle stages if provided
            if (isset($validated['stages'])) {
                $stagesData = $validated['stages'];
                $existingStageIds = [];
                
                foreach ($stagesData as $stageData) {
                    // Map frontend field names to backend field names
                    $mappedStageData = [
                        'name' => $stageData['name'],
                        'description' => $stageData['description'] ?? '',
                        'max_days_in_stage' => $stageData['duration'] ?? null,
                        'hours' => $stageData['hours'] ?? null,
                        'minutes' => $stageData['minutes'] ?? null,
                        'order' => $stageData['order'] ?? 0,
                        'probability' => $stageData['probability'] ?? 0,
                        'default_follow_up_days' => $stageData['followUpDays'] ?? null,
                        'follow_up_action' => $stageData['followUpAction'] ?? null,
                        'status' => $stageData['status'] ?? 'active',
                        'is_filling_stage' => $stageData['is_filling_stage'] ?? false,
                        'is_produced_good_stage' => $stageData['is_produced_good_stage'] ?? false,
                        'is_final_stage' => $stageData['is_final_stage'] ?? false,
                    ];

                    if (isset($stageData['id']) && is_numeric($stageData['id'])) {
                        // Update existing stage
                        $stage = $pipeline->stages()->where('id', $stageData['id'])->first();
                        if ($stage) {
                            $stage->update($mappedStageData);
                            $existingStageIds[] = $stage->id;
                        }
                    } else {
                        // Create new stage
                        $newStage = $pipeline->stages()->create($mappedStageData);
                        $existingStageIds[] = $newStage->id;
                    }
                }
                
                // Delete stages that are not in the updated list
                $pipeline->stages()->whereNotIn('id', $existingStageIds)->delete();
            }

            $pipeline->load('stages');

            return $pipeline;
        }, 'Pipeline updated successfully', 'Failed to update pipeline');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $pipeline = Pipeline::findOrFail($id);
            $pipeline->delete();

            return ['message' => 'Pipeline deleted successfully'];
        }, 'Pipeline deleted successfully', 'Failed to delete pipeline');
    }

    /**
     * Get only active pipelines for dropdowns.
     */
    public function active(): JsonResponse
    {
        return $this->doDBTransaction(function () {
            $pipelines = Pipeline::active()->select('id', 'name', 'code', 'model')->get();
            return $pipelines;
        }, 'Active pipelines retrieved successfully', 'Failed to retrieve pipelines');
    }

    /**
     * Get pipelines by model type.
     */
    public function byModel(string $model): JsonResponse
    {
        return $this->doDBTransaction(function () use ($model) {
            $pipelines = Pipeline::byModel($model)->with('stages')->get();
            return $pipelines;
        }, 'Pipelines retrieved successfully', 'Failed to retrieve pipelines by model');
    }

    /**
     * Get all stages for specific pipeline.
     */
    public function stages(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $pipeline = Pipeline::findOrFail($id);
            $stages = $pipeline->stages;
            return $stages;
        }, 'Pipeline stages retrieved successfully', 'Failed to retrieve pipeline stages');
    }

    /**
     * Duplicate existing pipeline.
     */
    public function duplicate(string $id): JsonResponse
    {
        return $this->doDBTransaction(function () use ($id) {
            $originalPipeline = Pipeline::with('stages')->findOrFail($id);
            
            // Create new pipeline with duplicated data
            $newPipeline = Pipeline::create([
                'code' => $originalPipeline->code . '_copy_' . time(),
                'name' => $originalPipeline->name . ' (Copy)',
                'model' => $originalPipeline->model,
                'description' => $originalPipeline->description,
                'is_default' => false, // Copy should not be default
                'status' => $originalPipeline->status
            ]);

            // Duplicate stages
            foreach ($originalPipeline->stages as $stage) {
                $newPipeline->stages()->create([
                    'name' => $stage->name,
                    'order' => $stage->order,
                    'probability' => $stage->probability,
                    'default_follow_up_days' => $stage->default_follow_up_days,
                    'is_follow_up_required' => $stage->is_follow_up_required,
                    'max_days_in_stage' => $stage->max_days_in_stage
                ]);
            }

            $newPipeline->load('stages');
            return $newPipeline;
        }, 'Pipeline duplicated successfully', 'Failed to duplicate pipeline');
    }

    /**
     * Generate a unique pipeline code
     */
    private function generateUniquePipelineCode(): string
    {
        $prefix = 'PL';
        $currentYear = date('y');
        $sequence = 1;

        while (true) {
            $sequenceFormatted = str_pad($sequence, 4, '0', STR_PAD_LEFT);
            $code = "{$prefix}-{$sequenceFormatted}/{$currentYear}";

            // Check if this code already exists
            if (!Pipeline::where('code', $code)->exists()) {
                return $code;
            }

            $sequence++;
        }
    }
}
