<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\PipelineStageTransition;
use App\Models\Manufacturing\Production;
use App\Traits\ResponseTrait;
use App\Traits\DBTransactionTrait;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PipelineTransitionController extends Controller
{
    use ResponseTrait, DBTransactionTrait;

    /**
     * Get transition rules for a pipeline
     */
    public function getTransitionRules(Pipeline $pipeline): JsonResponse
    {
        try {
            $transitions = $pipeline->stageTransitions()
                ->with(['fromStage', 'toStage'])
                ->get();

            return $this->sendResponse($transitions, 'Transition rules retrieved successfully');
        } catch (\Exception $e) {
            return $this->sendError('Failed to retrieve transition rules: ' . $e->getMessage());
        }
    }

    /**
     * Save transition rules for a pipeline
     */
    public function saveTransitionRules(Request $request, Pipeline $pipeline): JsonResponse
    {
        return $this->doDBTransaction(
            function () use ($request, $pipeline) {
                $validated = $request->validate([
                    'rules' => 'required|array',
                    'rules.*.from_stage_id' => 'required|exists:pipeline_stages,id',
                    'rules.*.to_stage_id' => 'required|exists:pipeline_stages,id',
                    'rules.*.is_allowed' => 'required|boolean'
                ]);

                // Verify all stages belong to the pipeline
                $stageIds = collect($validated['rules'])
                    ->pluck('from_stage_id')
                    ->merge(collect($validated['rules'])->pluck('to_stage_id'))
                    ->unique();

                $pipelineStageIds = $pipeline->stages()->pluck('id');
                $invalidStages = $stageIds->diff($pipelineStageIds);

                if ($invalidStages->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'rules' => 'Some stages do not belong to this pipeline'
                    ]);
                }

                // Delete existing transitions for this pipeline
                $pipeline->stageTransitions()->delete();

                // Create new transitions
                $transitions = [];
                foreach ($validated['rules'] as $rule) {
                    $transitions[] = [
                        'pipeline_id' => $pipeline->id,
                        'from_stage_id' => $rule['from_stage_id'],
                        'to_stage_id' => $rule['to_stage_id'],
                        'is_allowed' => $rule['is_allowed'],
                        'created_at' => now(),
                        'updated_at' => now()
                    ];
                }

                PipelineStageTransition::insert($transitions);

                // Fetch the saved transitions with stage information
                $savedTransitions = $pipeline->stageTransitions()
                    ->with(['fromStage', 'toStage'])
                    ->get()
                    ->map(function ($transition) {
                        return [
                            'id' => $transition->id,
                            'from_stage' => [
                                'id' => $transition->fromStage->id,
                                'name' => $transition->fromStage->name,
                                'order' => $transition->fromStage->order
                            ],
                            'to_stage' => [
                                'id' => $transition->toStage->id,
                                'name' => $transition->toStage->name,
                                'order' => $transition->toStage->order
                            ],
                            'is_allowed' => $transition->is_allowed
                        ];
                    });

                return $this->sendResponse([
                    'pipeline_id' => $pipeline->id,
                    'pipeline_name' => $pipeline->name,
                    'total_rules' => $savedTransitions->count(),
                    'transition_rules' => $savedTransitions
                ], 'Transition rules saved successfully');
            },
            'Transition rules saved successfully',
            'Failed to save transition rules'
        );
    }

    /**
     * Get allowed transitions for current stage
     */
    public function getAllowedTransitions(Pipeline $pipeline, PipelineStage $currentStage): JsonResponse
    {
        try {
            // Verify the stage belongs to the pipeline
            if ($currentStage->pipeline_id !== $pipeline->id) {
                return $this->sendError('Stage does not belong to this pipeline', [], 404);
            }

            // Get all allowed transitions from current stage
            $allowedTransitions = $pipeline->stageTransitions()
                ->where('from_stage_id', $currentStage->id)
                ->where('is_allowed', true)
                ->with('toStage')
                ->get()
                ->map(function ($transition) use ($currentStage) {
                    return [
                        'stage_id' => $transition->toStage->id,
                        'stage_name' => $transition->toStage->name,
                        'is_current' => $transition->toStage->id === $currentStage->id
                    ];
                });

            return $this->sendResponse([
                'allowed_transitions' => $allowedTransitions
            ], 'Allowed transitions retrieved successfully');
        } catch (\Exception $e) {
            return $this->sendError('Failed to retrieve allowed transitions: ' . $e->getMessage());
        }
    }

    /**
     * Validate transition for a production
     */
    public function validateTransition(Request $request, Production $production): JsonResponse
    {
        try {
            $validated = $request->validate([
                'current_stage_id' => 'required|exists:pipeline_stages,id',
                'target_stage_id' => 'required|exists:pipeline_stages,id'
            ]);

            // Get the pipeline from production
            $pipeline = $production->pipeline;
            if (!$pipeline) {
                return $this->sendError('Production does not have an associated pipeline', [], 404);
            }

            // Verify both stages belong to the pipeline
            $pipelineStageIds = $pipeline->stages()->pluck('id');
            if (!$pipelineStageIds->contains($validated['current_stage_id']) || 
                !$pipelineStageIds->contains($validated['target_stage_id'])) {
                return $this->sendError('Stages do not belong to the production pipeline', [], 400);
            }

            // Check if transition is allowed
            $transition = $pipeline->stageTransitions()
                ->where('from_stage_id', $validated['current_stage_id'])
                ->where('to_stage_id', $validated['target_stage_id'])
                ->first();

            $isAllowed = $transition ? $transition->is_allowed : false;

            return $this->sendResponse([
                'is_allowed' => $isAllowed,
                'message' => $isAllowed ? 'Transition is allowed' : 'Transition is not allowed'
            ], 'Transition validation completed');
        } catch (\Exception $e) {
            return $this->sendError('Failed to validate transition: ' . $e->getMessage());
        }
    }
}
