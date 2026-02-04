<?php

namespace App\Http\Requests\Manufacturing;

use App\Models\Manufacturing\Production;
use App\Models\PipelineStage;
use App\Models\Workflow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * STEP 8: Stage Completion Validation Request
 * 
 * Purpose: Prevent skipping stages or completing out of order.
 * 
 * Custom Validation Rules:
 * - User cannot complete stage X if stage X-1 is not completed
 * - User cannot mark as "Completed" if not on last stage
 * - Stages must be completed in order
 * 
 * Special Rule for Last Stage:
 * - Only allow "Complete" status on the last stage of pipeline
 * - For other stages, use "In Progress" or "Completed" but not final "Complete"
 */
class UpdateProductionStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => 'required|string',
            'stage_id' => 'nullable|exists:pipeline_stages,id',
            'current_stage' => 'nullable|string',
            'progress' => 'nullable|numeric|min:0|max:100',
            'operator_notes' => 'nullable|string|max:1000',
            'quality_check' => 'nullable|boolean',
            'selected_material' => 'nullable|string|max:255',
            'consumed_quantity' => 'nullable|numeric|min:0',
            'assigned_to' => 'nullable|exists:users,id',
            'completed_by' => 'nullable|exists:users,id',
            'consumed_items' => 'nullable|array',
            'consumed_items.*.material_id' => 'required_with:consumed_items|integer',
            'consumed_items.*.consumed_quantity' => 'required_with:consumed_items|numeric|min:0',
            'consumed_items.*.unit' => 'required_with:consumed_items|string|max:50',
            'consumed_items.*.is_formula_item' => 'required_with:consumed_items|boolean',
            'consumed_items.*.max_quantity' => 'nullable|numeric|min:0',
            'consumed_items.*.notes' => 'nullable|string|max:1000',
            'previous_batch_id' => 'nullable|exists:productions,id',
            'previous_batch_quantity' => 'nullable|numeric|min:0',
            'include_previous_batch' => 'nullable|boolean',
            // Additional materials from modal input (Step 7.4)
            'additional_materials' => 'nullable|array',
            'additional_materials.*.raw_product_id' => 'required_with:additional_materials|exists:raw_products,id',
            'additional_materials.*.quantity' => 'required_with:additional_materials|numeric|min:0',
            'additional_materials.*.unit' => 'nullable|string|max:50',
            'additional_materials.*.notes' => 'nullable|string|max:500',
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateStageCompletion($validator);
        });
    }

    /**
     * Validate stage completion order and rules.
     *
     * @param  \Illuminate\Validation\Validator  $validator
     * @return void
     */
    protected function validateStageCompletion(Validator $validator): void
    {
        $productionId = $this->route('id');
        $production = Production::with(['pipeline.stages', 'currentStage', 'workflows'])->find($productionId);

        if (!$production) {
            $validator->errors()->add('production', 'Production not found.');
            return;
        }

        $requestedStageId = $this->input('stage_id');
        $requestedStatus = $this->input('status');

        // If no stage_id provided, use current stage
        if (!$requestedStageId) {
            $requestedStageId = $production->current_stage_id;
        }

        // Get all pipeline stages ordered by their order
        $pipelineStages = PipelineStage::where('pipeline_id', $production->pipeline_id)
            ->orderBy('order')
            ->get();

        if ($pipelineStages->isEmpty()) {
            $validator->errors()->add('pipeline', 'No stages found for this production pipeline.');
            return;
        }

        // Find the requested stage
        $requestedStage = $pipelineStages->firstWhere('id', $requestedStageId);
        if (!$requestedStage) {
            $validator->errors()->add('stage_id', 'Invalid stage for this production pipeline.');
            return;
        }

        // Get current stage
        $currentStage = $pipelineStages->firstWhere('id', $production->current_stage_id);
        $currentStageOrder = $currentStage ? $currentStage->order : 0;
        $requestedStageOrder = $requestedStage->order;

        // ===== RULE 1: Cannot skip stages (must complete in order) =====
        if ($requestedStageOrder > $currentStageOrder + 1) {
            // User is trying to skip stages
            $skippedStages = $pipelineStages->filter(function ($stage) use ($currentStageOrder, $requestedStageOrder) {
                return $stage->order > $currentStageOrder && $stage->order < $requestedStageOrder;
            })->pluck('name')->implode(', ');

            $validator->errors()->add(
                'stage_id',
                "Cannot skip stages. You must complete the following stages first: {$skippedStages}"
            );
            return;
        }

        // ===== RULE 2: Previous stage must be completed before moving to next =====
        if ($requestedStageOrder > $currentStageOrder) {
            // Moving to next stage - check if current stage is completed
            $currentStageWorkflow = Workflow::where('source_id', $production->id)
                ->where('source_type', Production::class)
                ->where('pipeline_stage_id', $production->current_stage_id)
                ->latest()
                ->first();

            if (!$currentStageWorkflow || !in_array($currentStageWorkflow->status, ['completed', 'done', 'finished'])) {
                $validator->errors()->add(
                    'stage_id',
                    "Cannot move to next stage. Current stage '{$currentStage->name}' must be completed first."
                );
                return;
            }
        }

        // ===== RULE 3: Cannot mark as "Completed" if not on last stage =====
        $lastStage = $pipelineStages->last();
        $isLastStage = $lastStage && $requestedStage->id === $lastStage->id;

        // Normalize status for comparison
        $normalizedStatus = strtolower($requestedStatus);
        $finalStatuses = ['completed', 'complete', 'done', 'finished'];

        if (in_array($normalizedStatus, $finalStatuses) && !$isLastStage) {
            $validator->errors()->add(
                'status',
                "Cannot mark production as 'Completed'. This is only allowed on the last stage ('{$lastStage->name}'). " .
                "Current stage: '{$requestedStage->name}'. Use 'In Progress' or stage-specific completion status instead."
            );
            return;
        }

        // ===== RULE 4: Validate stage-specific requirements =====
        // Check if trying to complete Produced Goods stage without reserves
        if ($requestedStage->is_produced_good_stage && in_array($normalizedStatus, ['completed', 'complete', 'done'])) {
            // Verify that stock was reserved during production initiation
            if (!$production->is_stock_reserved) {
                $validator->errors()->add(
                    'status',
                    "Cannot complete Produced Goods stage. Stock was not reserved during production initiation. " .
                    "Please ensure materials are reserved before completing this stage."
                );
                return;
            }
        }

        // ===== RULE 5: Cannot go backwards in stages (optional - can be disabled) =====
        // Uncomment the following if you want to prevent going back to previous stages
        /*
        if ($requestedStageOrder < $currentStageOrder) {
            $validator->errors()->add(
                'stage_id',
                "Cannot move to a previous stage. Current stage: '{$currentStage->name}', " .
                "Requested stage: '{$requestedStage->name}'. Stage progression must be forward."
            );
            return;
        }
        */
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Production status is required.',
            'stage_id.exists' => 'The selected stage does not exist.',
            'consumed_items.*.material_id.required_with' => 'Material ID is required for each consumed item.',
            'consumed_items.*.consumed_quantity.required_with' => 'Consumed quantity is required for each consumed item.',
            'consumed_items.*.consumed_quantity.min' => 'Consumed quantity must be at least 0.',
            'additional_materials.*.raw_product_id.exists' => 'The selected additional material does not exist.',
            'additional_materials.*.quantity.min' => 'Additional material quantity must be at least 0.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'stage_id' => 'pipeline stage',
            'consumed_items.*.material_id' => 'material',
            'consumed_items.*.consumed_quantity' => 'consumed quantity',
            'additional_materials.*.raw_product_id' => 'additional material',
            'additional_materials.*.quantity' => 'additional material quantity',
        ];
    }
}
