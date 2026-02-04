<?php

namespace App\Http\Controllers\API;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\Production;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Models\Workflow;
use App\Models\Inventory\RawProduct;
use App\Models\Warehouse\ProductStock;
use App\Models\Manufacturing\VersionIngredient;
use App\Models\WorkflowItemConsumption;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;

class WorkflowController extends BaseAPIController
{
    /**
     * Get current stage and available next stages for a workflow
     */
    public function getCurrentStageAndNextStages(Request $request)
    {
        $request->validate([
            'source_id' => 'required|integer',
            'source_type' => 'required|string',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Get current workflow
            $workflow = Workflow::where('source_id', $request->source_id)
                ->where('source_type', $request->source_type)
                ->with(['pipelineStage.pipeline.stages', 'assignedTo', 'completedBy'])
                ->latest()
                ->first();

            if (!$workflow) {
                throw new \Exception('No workflow found for the specified source');
            }

            $currentStage = $workflow->pipelineStage;
            $pipeline = $currentStage->pipeline;
            
            // Get all stages in the pipeline
            $allStages = $pipeline->stages()->orderBy('order')->get();
            
            // Find current stage index
            $currentStageIndex = $allStages->search(function ($stage) use ($currentStage) {
                return $stage->id === $currentStage->id;
            });

            // Get available next stages (current + 1 and current + 2 for flexibility)
            $nextStages = $allStages->slice($currentStageIndex + 1, 2)->values();
            
            // Get previous stage for reverse capability
            $previousStage = $currentStageIndex > 0 ? $allStages[$currentStageIndex - 1] : null;

            return [
                'current_workflow' => [
                    'id' => $workflow->id,
                    'status' => $workflow->status,
                    'percentage_progress' => $workflow->percentage_progress,
                    'is_quality_checked_completed' => $workflow->is_quality_checked_completed,
                    'operator_note' => $workflow->operator_note,
                    'assigned_to' => $workflow->assignedTo,
                    'completed_by' => $workflow->completedBy,
                    'created_at' => $workflow->created_at,
                    'updated_at' => $workflow->updated_at,
                ],
                'current_stage' => [
                    'id' => $currentStage->id,
                    'name' => $currentStage->name,
                    'order' => $currentStage->order,
                    'probability' => $currentStage->probability,
                    'description' => $currentStage->description,
                ],
                'next_stages' => $nextStages->map(function ($stage) {
                    return [
                        'id' => $stage->id,
                        'name' => $stage->name,
                        'order' => $stage->order,
                        'probability' => $stage->probability,
                        'description' => $stage->description,
                    ];
                }),
                'previous_stage' => $previousStage ? [
                    'id' => $previousStage->id,
                    'name' => $previousStage->name,
                    'order' => $previousStage->order,
                    'probability' => $previousStage->probability,
                    'description' => $previousStage->description,
                ] : null,
                'pipeline_info' => [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'code' => $pipeline->code,
                    'total_stages' => $allStages->count(),
                    'current_stage_position' => $currentStageIndex + 1,
                ],
            ];
        }, 'Current stage and next stages retrieved successfully', 'Failed to retrieve stage information');
    }

    /**
     * Update workflow status with comprehensive validation
     */
    public function updateWorkflowStatus(Request $request, Workflow $workflow)
    {
        $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(['pending', 'in_progress', 'quality_check', 'completed', 'cancelled'])
            ],
            'stage_id' => 'nullable|exists:pipeline_stages,id',
            'assigned_to_id' => 'nullable|exists:users,id',
            'percentage_progress' => 'nullable|numeric|min:0|max:100',
            'operator_note' => 'nullable|string|max:1000',
            'is_quality_checked_completed' => 'nullable|boolean',
            'force_update' => 'nullable|boolean', // For admin override
        ]);

        return $this->doDBTransaction(function () use ($request, $workflow) {
            // Validate stage progression if stage_id is provided
            if ($request->stage_id && !$this->canProgressToStage($workflow, $request->stage_id, $request->force_update ?? false)) {
                throw new \Exception('Invalid stage progression. Cannot move to the specified stage.');
            }

            // Validate status transition
            if (!$this->canTransitionToStatus($workflow->status, $request->status, $request->force_update ?? false)) {
                throw new \Exception('Invalid status transition. Cannot move from ' . $workflow->status . ' to ' . $request->status);
            }

            // Calculate automatic progress if not provided
            $progressPercentage = $request->percentage_progress;
            if ($progressPercentage === null && $request->stage_id) {
                $progressPercentage = $this->calculateStageProgress($request->stage_id);
            }

            // Update workflow
            $workflow->update([
                'status' => $request->status,
                'pipeline_stage_id' => $request->stage_id ?? $workflow->pipeline_stage_id,
                'assigned_to_id' => $request->assigned_to_id,
                'percentage_progress' => $progressPercentage ?? $workflow->percentage_progress,
                'is_quality_checked_completed' => $request->is_quality_checked_completed ?? $workflow->is_quality_checked_completed,
                'operator_note' => $request->operator_note,
                'completed_by_id' => $request->status === 'completed' ? auth()->id() : $workflow->completed_by_id,
            ]);

            // Update source model status if it's a Production
            if ($workflow->source_type === Production::class) {
                $production = Production::find($workflow->source_id);
                if ($production) {
                    $production->update([
                        'status' => $request->status,
                        'current_stage_id' => $request->stage_id ?? $production->current_stage_id,
                    ]);
                }
            }

            // Record activity
            $this->recordActivity(
                $workflow,
                "Workflow status updated to {$request->status}" . ($request->stage_id ? " and moved to stage {$request->stage_id}" : ""),
                EventTypeEnum::STATUS_UPDATED->value
            );

            return $workflow->load(['pipelineStage', 'assignedTo', 'completedBy', 'source']);
        }, 'Workflow status updated successfully', 'Failed to update workflow status');
    }

    /**
     * Check reverse status permissions
     */
    public function checkReverseStatusPermissions(Request $request)
    {
        $request->validate([
            'workflow_id' => 'required|exists:workflows,id',
            'target_status' => 'required|string',
            'target_stage_id' => 'nullable|exists:pipeline_stages,id',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $workflow = Workflow::with(['pipelineStage'])->findOrFail($request->workflow_id);
            $user = auth()->user();

            $canReverse = $this->canReverseStatus($workflow, $request->target_status, $request->target_stage_id);
            $hasPermission = $this->hasReversePermission($user, $workflow);

            $reasons = [];
            if (!$canReverse) {
                $reasons[] = 'Status transition not allowed by business rules';
            }
            if (!$hasPermission) {
                $reasons[] = 'User does not have permission to reverse workflow status';
            }

            return [
                'can_reverse' => $canReverse && $hasPermission,
                'has_business_rule_permission' => $canReverse,
                'has_user_permission' => $hasPermission,
                'reasons' => $reasons,
                'current_status' => $workflow->status,
                'current_stage' => $workflow->pipelineStage->name,
                'target_status' => $request->target_status,
                'user_roles' => $user->is_admin ? ['admin'] : ['user'],
            ];
        }, 'Reverse status permissions checked successfully', 'Failed to check reverse status permissions');
    }

    /**
     * Get workflow history for a production
     */
    public function getWorkflowHistory(Request $request)
    {
        $request->validate([
            'source_id' => 'required|integer',
            'source_type' => 'required|string',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $workflows = Workflow::where('source_id', $request->source_id)
                ->where('source_type', $request->source_type)
                ->with(['pipelineStage', 'assignedTo', 'completedBy'])
                ->orderByDesc('created_at')
                ->limit($request->limit ?? 50)
                ->get();

            return $workflows->map(function ($workflow) {
                return [
                    'id' => $workflow->id,
                    'status' => $workflow->status,
                    'stage' => [
                        'id' => $workflow->pipelineStage->id,
                        'name' => $workflow->pipelineStage->name,
                        'order' => $workflow->pipelineStage->order,
                    ],
                    'percentage_progress' => $workflow->percentage_progress,
                    'is_quality_checked_completed' => $workflow->is_quality_checked_completed,
                    'operator_note' => $workflow->operator_note,
                    'assigned_to' => $workflow->assignedTo ? [
                        'id' => $workflow->assignedTo->id,
                        'name' => $workflow->assignedTo->name,
                        'email' => $workflow->assignedTo->email,
                    ] : null,
                    'completed_by' => $workflow->completedBy ? [
                        'id' => $workflow->completedBy->id,
                        'name' => $workflow->completedBy->name,
                        'email' => $workflow->completedBy->email,
                    ] : null,
                    'created_at' => $workflow->created_at,
                    'updated_at' => $workflow->updated_at,
                    'duration_in_stage' => $workflow->created_at->diffForHumans($workflow->updated_at),
                ];
            });
        }, 'Workflow history retrieved successfully', 'Failed to retrieve workflow history');
    }

    /**
     * Calculate and update progress percentage
     */
    public function calculateAndUpdateProgress(Request $request, Workflow $workflow)
    {
        $request->validate([
            'calculation_method' => 'nullable|string|in:stage_based,manual,time_based',
            'manual_percentage' => 'nullable|integer|min:0|max:100',
            'time_spent_hours' => 'nullable|numeric|min:0',
            'estimated_total_hours' => 'nullable|numeric|min:0.1',
        ]);

        return $this->doDBTransaction(function () use ($request, $workflow) {
            $method = $request->calculation_method ?? 'stage_based';
            $percentage = 0;

            switch ($method) {
                case 'stage_based':
                    $percentage = $this->calculateStageProgress($workflow->pipeline_stage_id);
                    break;
                
                case 'manual':
                    $percentage = $request->manual_percentage ?? 0;
                    break;
                
                case 'time_based':
                    if ($request->time_spent_hours && $request->estimated_total_hours) {
                        $percentage = min(100, ($request->time_spent_hours / $request->estimated_total_hours) * 100);
                    }
                    break;
            }

            $workflow->update([
                'percentage_progress' => round($percentage, 2),
            ]);

            // Record activity
            $this->recordActivity(
                $workflow,
                "Progress updated to {$percentage}% using {$method} method",
                EventTypeEnum::STATUS_UPDATED->value
            );

            return [
                'workflow_id' => $workflow->id,
                'previous_progress' => $workflow->getOriginal('percentage_progress'),
                'new_progress' => $workflow->percentage_progress,
                'calculation_method' => $method,
                'stage_info' => [
                    'id' => $workflow->pipelineStage->id,
                    'name' => $workflow->pipelineStage->name,
                    'order' => $workflow->pipelineStage->order,
                ],
            ];
        }, 'Progress percentage calculated and updated successfully', 'Failed to calculate and update progress');
    }

    /**
     * Validate stage progression rules
     */
    private function canProgressToStage($workflow, $targetStageId, $forceUpdate = false)
    {
        if ($forceUpdate && auth()->user()->is_admin) {
            return true;
        }

        $currentStage = $workflow->pipelineStage;
        $targetStage = PipelineStage::find($targetStageId);

        if (!$targetStage || $currentStage->pipeline_id !== $targetStage->pipeline_id) {
            return false;
        }

        // Allow same stage (for updates)
        if ($currentStage->id === $targetStage->id) {
            return true;
        }

        // Allow forward progression (next stage or skip one stage)
        if ($targetStage->order > $currentStage->order && $targetStage->order <= $currentStage->order + 2) {
            return true;
        }

        // Allow backward progression only one stage back for quality issues
        if ($targetStage->order === $currentStage->order - 1) {
            return true;
        }

        return false;
    }

    /**
     * Validate status transitions
     */
    private function canTransitionToStatus($currentStatus, $newStatus, $forceUpdate = false)
    {
        if ($forceUpdate && auth()->user()->is_admin) {
            return true;
        }

        $statusHierarchy = [
            'pending' => 0,
            'in_progress' => 1,
            'quality_check' => 2,
            'completed' => 3,
            'cancelled' => 4,
        ];

        $currentLevel = $statusHierarchy[$currentStatus] ?? 0;
        $newLevel = $statusHierarchy[$newStatus] ?? 0;

        // Allow transition to cancelled from any status
        if ($newStatus === 'cancelled') {
            return true;
        }

        // Allow transition to same status (for updates)
        if ($currentStatus === $newStatus) {
            return true;
        }

        // Only allow forward movement or specific backward movements
        if ($newLevel > $currentLevel) {
            return true;
        }

        // Allow specific backward movements
        $allowedBackwardTransitions = [
            'quality_check' => ['in_progress'],
            'completed' => ['quality_check'],
        ];

        return in_array($newStatus, $allowedBackwardTransitions[$currentStatus] ?? []);
    }

    /**
     * Calculate progress based on stage position
     */
    private function calculateStageProgress($stageId)
    {
        $stage = PipelineStage::with('pipeline.stages')->find($stageId);
        if (!$stage) {
            return 0;
        }

        $totalStages = $stage->pipeline->stages->count();
        $stagePosition = $stage->order;

        // Calculate percentage based on stage completion
        return round(($stagePosition / $totalStages) * 100, 2);
    }

    /**
     * Check if user has permission to reverse workflow status
     */
    private function hasReversePermission($user, $workflow)
    {
        // Admin can always reverse
        if ($user->is_admin) {
            return true;
        }

        // Quality controllers can reverse from completed to quality_check
        if ($user->is_admin && $workflow->status === 'completed') {
            return true;
        }

        // Assigned user can reverse within same day
        if ($workflow->assigned_to_id === $user->id && $workflow->updated_at->isToday()) {
            return true;
        }

        return false;
    }

    /**
     * Check if workflow can be reversed to target status
     */
    private function canReverseStatus($workflow, $targetStatus, $targetStageId = null)
    {
        // Cannot reverse from cancelled
        if ($workflow->status === 'cancelled') {
            return false;
        }

        // Cannot reverse to a higher status
        $statusHierarchy = [
            'pending' => 0,
            'in_progress' => 1,
            'quality_check' => 2,
            'completed' => 3,
        ];

        $currentLevel = $statusHierarchy[$workflow->status] ?? 0;
        $targetLevel = $statusHierarchy[$targetStatus] ?? 0;

        if ($targetLevel >= $currentLevel) {
            return false;
        }

        // Check stage progression if stage is specified
        if ($targetStageId) {
            return $this->canProgressToStage($workflow, $targetStageId, false);
        }

        return true;
    }

    /**
     * Get dynamic status options for workflow
     */
    public function getWorkflowStatuses()
    {
        return $this->doDBTransaction(function () {
            $statuses = [
                [
                    'value' => 'pending',
                    'label' => 'Pending',
                    'description' => 'Workflow is waiting to be started',
                    'color' => '#fbbf24',
                    'icon' => 'clock',
                ],
                [
                    'value' => 'in_progress',
                    'label' => 'In Progress',
                    'description' => 'Workflow is currently being executed',
                    'color' => '#3b82f6',
                    'icon' => 'play',
                ],
                [
                    'value' => 'quality_check',
                    'label' => 'Quality Check',
                    'description' => 'Workflow is under quality review',
                    'color' => '#f59e0b',
                    'icon' => 'shield-check',
                ],
                [
                    'value' => 'completed',
                    'label' => 'Completed',
                    'description' => 'Workflow has been successfully completed',
                    'color' => '#10b981',
                    'icon' => 'check-circle',
                ],
                [
                    'value' => 'cancelled',
                    'label' => 'Cancelled',
                    'description' => 'Workflow has been cancelled',
                    'color' => '#ef4444',
                    'icon' => 'x-circle',
                ],
            ];

            return $statuses;
        }, 'Workflow statuses retrieved successfully', 'Failed to retrieve workflow statuses');
    }

    /**
     * Update production status with workflow validation
     */
    public function updateProductionStatus(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'status' => 'required|string|in:pending,in_progress,quality_check,completed,cancelled',
            'stage_id' => 'nullable|exists:pipeline_stages,id',
            'notes' => 'nullable|string|max:1000',
            'employee_id' => 'nullable|exists:employees,id',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $production = Production::findOrFail($request->production_id);
            
            // Find or create workflow for this production
            $workflow = Workflow::where('workflowable_type', 'App\\Models\\Production')
                ->where('workflowable_id', $production->id)
                ->first();

            if (!$workflow) {
                // Create new workflow if none exists
                $workflow = new Workflow([
                    'workflowable_type' => 'App\\Models\\Production',
                    'workflowable_id' => $production->id,
                    'pipeline_stage_id' => $request->stage_id ?? $production->pipeline_stage_id,
                    'status' => 'pending',
                    'assigned_to' => $request->employee_id,
                ]);
                $workflow->save();
            }

            // Validate status transition
            if (!$this->canProgressToStatus($workflow, $request->status)) {
                throw new \Exception('Invalid status transition from ' . $workflow->status . ' to ' . $request->status);
            }

            // Update workflow
            $workflow->status = $request->status;
            if ($request->stage_id) {
                $workflow->pipeline_stage_id = $request->stage_id;
            }
            if ($request->employee_id) {
                $workflow->assigned_to = $request->employee_id;
            }
            $workflow->notes = $request->notes;
            $workflow->save();

            // Update production status and stage
            $production->status = $request->status;
            if ($request->stage_id) {
                $production->pipeline_stage_id = $request->stage_id;
            }
            $production->save();

            return [
                'workflow' => $workflow->load(['assignedEmployee', 'stage']),
                'production' => $production->load(['currentStage', 'pipeline']),
                'message' => 'Production status updated successfully',
            ];
        }, 'Production status updated successfully', 'Failed to update production status');
    }

    /**
     * Get materials for production with remaining quantities
     */
    public function getProductionMaterials($productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            $production = Production::with(['formulationVersion.ingredients.rawProduct'])
                ->findOrFail($productionId);

            if (!$production->formulationVersion) {
                throw new \Exception('Production does not have a formulation version assigned');
            }

            $materials = $production->formulationVersion->ingredients->map(function ($ingredient) use ($production) {
                $rawProduct = $ingredient->rawProduct;
                
                // Calculate required quantity based on production quantity
                $batchSize = $production->formulationVersion->batch_size ?? 1;
                $productionQuantity = $production->quantity ?? $batchSize;
                $ratio = $productionQuantity / $batchSize;
                $requiredQuantity = $ingredient->quantity * $ratio;

                // Get consumed quantity from workflow item consumptions
                $consumedQuantity = WorkflowItemConsumption::whereHas('workflow', function($query) use ($production) {
                    $query->where('source_id', $production->id)
                          ->where('source_type', Production::class);
                })->where('raw_product_id', $rawProduct->id)
                  ->sum('quantity_consumed') ?? 0;

                $remainingQuantity = $requiredQuantity - $consumedQuantity;

                // Get current stock
                $currentStock = $this->getCurrentStock($rawProduct->id);

                return [
                    'id' => $rawProduct->id,
                    'name' => $rawProduct->name,
                    'code' => $rawProduct->code,
                    'unit' => $rawProduct->unit,
                    'required_quantity' => round($requiredQuantity, 4),
                    'consumed_quantity' => round($consumedQuantity, 4),
                    'remaining_quantity' => round($remainingQuantity, 4),
                    'current_stock' => round($currentStock, 4),
                    'is_sufficient' => $currentStock >= $remainingQuantity,
                    'shortage' => $currentStock < $remainingQuantity ? round($remainingQuantity - $currentStock, 4) : 0,
                    'percentage_consumed' => $requiredQuantity > 0 ? round(($consumedQuantity / $requiredQuantity) * 100, 2) : 0,
                ];
            });

            return [
                'production' => [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'quantity' => $production->quantity,
                    'status' => $production->status,
                ],
                'formulation' => [
                    'id' => $production->formulationVersion->id,
                    'name' => $production->formulationVersion->formulation->name ?? 'Unknown',
                    'version' => $production->formulationVersion->version,
                    'batch_size' => $production->formulationVersion->batch_size,
                ],
                'materials' => $materials,
                'summary' => [
                    'total_materials' => $materials->count(),
                    'fully_consumed' => $materials->where('remaining_quantity', '<=', 0)->count(),
                    'partially_consumed' => $materials->where('consumed_quantity', '>', 0)->where('remaining_quantity', '>', 0)->count(),
                    'not_consumed' => $materials->where('consumed_quantity', 0)->count(),
                    'insufficient_stock' => $materials->where('is_sufficient', false)->count(),
                ],
            ];
        }, 'Production materials retrieved successfully', 'Failed to retrieve production materials');
    }

    /**
     * Record material consumption for workflow
     */
    public function consumeMaterials(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'materials' => 'required|array|min:1',
            'materials.*.raw_product_id' => 'required|exists:raw_products,id',
            'materials.*.consumed_quantity' => 'required|numeric|min:0.0001',
            'materials.*.notes' => 'nullable|string|max:500',
            'consumed_by' => 'nullable|exists:employees,id',
            'consumption_date' => 'nullable|date',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $production = Production::findOrFail($request->production_id);
            $consumptionRecords = [];

            foreach ($request->materials as $material) {
                // Validate stock availability
                $currentStock = $this->getCurrentStock($material['raw_product_id']);
                if ($currentStock < $material['consumed_quantity']) {
                    throw new \Exception('Insufficient stock for material ID: ' . $material['raw_product_id']);
                }

                // Create workflow item consumption record
                $workflow = Workflow::where('source_id', $production->id)
                    ->where('source_type', Production::class)
                    ->first();
                
                if ($workflow) {
                    $consumption = WorkflowItemConsumption::create([
                        'workflow_id' => $workflow->id,
                        'raw_product_id' => $material['raw_product_id'],
                        'quantity_consumed' => $material['consumed_quantity'],
                        'consumed_by_id' => $request->consumed_by ?? auth()->id(),
                        'consumed_at' => $request->consumption_date ?? now(),
                    ]);
                }

                // Update inventory (reduce stock)
                $this->updateInventoryStock($material['raw_product_id'], -$material['consumed_quantity']);

                $consumptionRecords[] = $consumption->load(['rawProduct', 'consumedBy']);
            }

            return [
                'production' => $production,
                'consumption_records' => $consumptionRecords,
                'total_consumed' => count($consumptionRecords),
                'message' => 'Material consumption recorded successfully',
            ];
        }, 'Material consumption recorded successfully', 'Failed to record material consumption');
    }

    /**
     * Check if workflow status can be reversed
     */
    public function checkReverseStatus($workflowId)
    {
        return $this->doDBTransaction(function () use ($workflowId) {
            $workflow = Workflow::with(['stage', 'assignedEmployee'])->findOrFail($workflowId);

            $canReverse = $this->canReverseWorkflow($workflow);
            $reversibleStatuses = [];

            if ($canReverse) {
                $statusHierarchy = [
                    'pending' => 0,
                    'in_progress' => 1,
                    'quality_check' => 2,
                    'completed' => 3,
                ];

                $currentLevel = $statusHierarchy[$workflow->status] ?? 0;

                foreach ($statusHierarchy as $status => $level) {
                    if ($level < $currentLevel) {
                        $reversibleStatuses[] = [
                            'value' => $status,
                            'label' => ucfirst(str_replace('_', ' ', $status)),
                            'can_reverse' => true,
                        ];
                    }
                }
            }

            return [
                'workflow' => [
                    'id' => $workflow->id,
                    'current_status' => $workflow->status,
                    'current_stage' => $workflow->stage ? [
                        'id' => $workflow->stage->id,
                        'name' => $workflow->stage->name,
                    ] : null,
                ],
                'can_reverse' => $canReverse,
                'reversible_statuses' => $reversibleStatuses,
                'reasons' => $canReverse ? [] : [
                    'Workflow cannot be reversed from current status',
                    'Check workflow permissions and status hierarchy',
                ],
            ];
        }, 'Reverse status check completed successfully', 'Failed to check reverse status');
    }

    /**
     * Helper method to get current stock for a raw product
     */
    private function getCurrentStock($rawProductId)
    {
        return ProductStock::where('raw_product_id', $rawProductId)
            ->where('company_id', auth()->user()->company_id)
            ->where('branch_id', auth()->user()->branch_id)
            ->sum('quantity') ?? 0;
    }

    /**
     * Helper method to update inventory stock
     */
    private function updateInventoryStock($rawProductId, $quantityChange)
    {
        $stock = ProductStock::where('raw_product_id', $rawProductId)
            ->where('company_id', auth()->user()->company_id)
            ->where('branch_id', auth()->user()->branch_id)
            ->first();
        
        if ($stock) {
            $stock->quantity += $quantityChange;
            $stock->save();
        }
    }

    /**
     * Assign workflow to employee
     */
    public function assignWorkflow(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'employee_id' => 'required|exists:users,id',
            'stage_id' => 'nullable|exists:pipeline_stages,id',
            'priority' => 'nullable|string|in:low,medium,high,urgent',
            'due_date' => 'nullable|date|after:now',
            'notes' => 'nullable|string|max:1000',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $production = Production::findOrFail($request->production_id);
            
            // Find or create workflow for this production
            $workflow = Workflow::where('workflowable_type', 'App\\Models\\Production')
                ->where('workflowable_id', $production->id)
                ->first();

            if (!$workflow) {
                // Create new workflow
                $workflow = new Workflow([
                    'workflowable_type' => 'App\\Models\\Production',
                    'workflowable_id' => $production->id,
                    'pipeline_stage_id' => $request->stage_id ?? $production->pipeline_stage_id,
                    'status' => 'pending',
                ]);
            }

            // Update assignment details
            $workflow->assigned_to = $request->employee_id;
            $workflow->priority = $request->priority ?? 'medium';
            $workflow->due_date = $request->due_date;
            $workflow->notes = $request->notes;
            $workflow->assigned_at = now();
            $workflow->save();

            // Load relationships for response
            $workflow->load(['assignedEmployee', 'stage', 'workflowable']);

            return [
                'workflow' => [
                    'id' => $workflow->id,
                    'status' => $workflow->status,
                    'priority' => $workflow->priority,
                    'due_date' => $workflow->due_date,
                    'assigned_at' => $workflow->assigned_at,
                    'notes' => $workflow->notes,
                    'assigned_employee' => $workflow->assignedEmployee ? [
                        'id' => $workflow->assignedEmployee->id,
                        'name' => $workflow->assignedEmployee->name,
                        'email' => $workflow->assignedEmployee->email,
                        'employee_code' => $workflow->assignedEmployee->employee->employee_code ?? null,
                    ] : null,
                    'stage' => $workflow->stage ? [
                        'id' => $workflow->stage->id,
                        'name' => $workflow->stage->name,
                        'description' => $workflow->stage->description,
                    ] : null,
                ],
                'production' => [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'status' => $production->status,
                ],
                'message' => 'Workflow assigned successfully',
            ];
        }, 'Workflow assigned successfully', 'Failed to assign workflow');
    }

    /**
     * Mark workflow as completed by employee
     */
    public function completeWorkflow(Request $request)
    {
        $request->validate([
            'workflow_id' => 'required|exists:workflows,id',
            'completion_notes' => 'nullable|string|max:1000',
            'quality_check_required' => 'nullable|boolean',
            'next_stage_id' => 'nullable|exists:pipeline_stages,id',
            'attachments' => 'nullable|array',
            'attachments.*' => 'file|max:10240', // 10MB max per file
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $workflow = Workflow::with(['workflowable', 'assignedEmployee', 'stage'])
                ->findOrFail($request->workflow_id);

            // Verify the workflow can be completed
            if ($workflow->status === 'completed') {
                throw new \Exception('Workflow is already completed');
            }

            if ($workflow->status === 'cancelled') {
                throw new \Exception('Cannot complete a cancelled workflow');
            }

            // Check if current user is assigned to this workflow
            if ($workflow->assigned_to && $workflow->assigned_to !== auth()->id()) {
                throw new \Exception('You are not assigned to this workflow');
            }

            // Handle file attachments if provided
            $attachmentIds = [];
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $attachmentIds[] = uploadMedia($file, 'workflow_completion');
                }
            }

            // Update workflow status
            $newStatus = $request->quality_check_required ? 'quality_check' : 'completed';
            $workflow->status = $newStatus;
            $workflow->completed_at = now();
            $workflow->completion_notes = $request->completion_notes;
            $workflow->completed_by = auth()->id();
            
            // Update stage if specified
            if ($request->next_stage_id) {
                $workflow->pipeline_stage_id = $request->next_stage_id;
            }
            
            $workflow->save();

            // Update production status and stage
            if ($workflow->workflowable_type === 'App\\Models\\Production') {
                $production = $workflow->workflowable;
                $production->status = $newStatus;
                if ($request->next_stage_id) {
                    $production->pipeline_stage_id = $request->next_stage_id;
                }
                $production->save();
            }

            // Store attachments relationship if any
            if (!empty($attachmentIds)) {
                foreach ($attachmentIds as $attachmentId) {
                    $workflow->attachments()->create([
                        'media_id' => $attachmentId,
                        'type' => 'completion_attachment',
                    ]);
                }
            }

            // Calculate completion time
            $completionTime = $workflow->assigned_at ? 
                $workflow->assigned_at->diffForHumans($workflow->completed_at, true) : 
                'N/A';

            return [
                'workflow' => [
                    'id' => $workflow->id,
                    'status' => $workflow->status,
                    'completed_at' => $workflow->completed_at,
                    'completion_notes' => $workflow->completion_notes,
                    'completion_time' => $completionTime,
                    'completed_by' => [
                        'id' => auth()->id(),
                        'name' => auth()->user()->name,
                    ],
                    'attachments_count' => count($attachmentIds),
                ],
                'production' => $workflow->workflowable_type === 'App\\Models\\Production' ? [
                    'id' => $workflow->workflowable->id,
                    'batch_number' => $workflow->workflowable->batch_number,
                    'status' => $workflow->workflowable->status,
                ] : null,
                'next_action' => $newStatus === 'quality_check' ? 
                    'Workflow sent for quality check' : 
                    'Workflow completed successfully',
                'message' => 'Workflow completed successfully',
            ];
        }, 'Workflow completed successfully', 'Failed to complete workflow');
    }

    /**
     * Validate material consumption for a production
     */
    public function validateConsumption(Request $request)
    {
        $request->validate([
            'materialId' => 'required|exists:raw_products,id',
            'quantity' => 'required|numeric|min:0',
            'productionId' => 'required|exists:productions,id',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $materialId = $request->materialId;
            $quantity = $request->quantity;
            $productionId = $request->productionId;

            // Get the material
            $material = RawProduct::with('unit')->find($materialId);
            if (!$material) {
                return response()->json([
                    'success' => false,
                    'message' => 'Material not found',
                    'error' => "Material with ID {$materialId} does not exist",
                ], 404);
            }

            // Get the production
            $production = Production::find($productionId);
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$productionId} does not exist",
                ], 404);
            }

            // Check if material is part of the production's formulation
            $isInFormulation = $this->isMaterialInProductionFormulation($production, $materialId);
            
            if (!$isInFormulation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Material not in formulation',
                    'error' => "Material '{$material->name}' is not part of this production's formulation",
                ], 422);
            }

            // Get available stock quantity
            $availableQuantity = ProductStock::where('raw_product_id', $materialId)
                ->where('company_id', auth()->user()->company_id)
                ->where('branch_id', auth()->user()->branch_id)
                ->sum('quantity');

            // Get already consumed quantity for this production
            $consumedQuantity = $this->getConsumedQuantityForProduction($productionId, $materialId);

            // Get required quantity for this production
            $requiredQuantity = $this->getRequiredQuantityForProduction($production, $materialId);

            // Calculate remaining required quantity
            $remainingRequired = max(0, $requiredQuantity - $consumedQuantity);

            // Validate consumption
            $isValid = $availableQuantity >= $quantity;
            $remainingAfterConsumption = $availableQuantity - $quantity;

            // Additional validation: don't exceed remaining required quantity
            if ($quantity > $remainingRequired) {
                $isValid = false;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'is_valid' => $isValid,
                    'material_id' => $material->id,
                    'material_name' => $material->title,
                    'unit' => $material->unit->name ?? 'kg',
                    'requested_quantity' => round($quantity, 2),
                    'available_quantity' => round($availableQuantity, 2),
                    'remaining_after_consumption' => round($remainingAfterConsumption, 2),
                    'consumed_quantity' => round($consumedQuantity, 2),
                    'required_quantity' => round($requiredQuantity, 2),
                    'remaining_required' => round($remainingRequired, 2),
                    'validation_message' => $isValid 
                        ? 'Consumption is valid' 
                        : 'Insufficient stock or exceeds required quantity',
                    'cost_per_unit' => $material->cost ?? 0,
                    'total_cost' => round(($material->cost ?? 0) * $quantity, 2),
                ],
            ]);
        }, 'Consumption validation completed', 'Failed to validate consumption');
    }

    /**
     * Check if material is part of production's formulation
     */
    private function isMaterialInProductionFormulation($production, $materialId)
    {
        if ($production->version_id) {
            return VersionIngredient::where('version_id', $production->version_id)
                ->where('raw_product_id', $materialId)
                ->where('is_active', 1)
                ->exists();
        } elseif ($production->formula_id) {
            return $production->formulation->formulationItems()
                ->where('raw_product_id', $materialId)
                ->where('is_active', 1)
                ->exists();
        }
        
        return false;
    }

    /**
     * Get consumed quantity for a material in a production
     */
    private function getConsumedQuantityForProduction($productionId, $materialId)
    {
        // Get all workflows for this production
        $workflows = Workflow::where('source_id', $productionId)
            ->where('source_type', Production::class)
            ->pluck('id');
        
        if ($workflows->isEmpty()) {
            return 0;
        }
        
        // Sum consumed quantities from all workflows
        return WorkflowItemConsumption::whereIn('workflow_id', $workflows)
            ->where('raw_product_id', $materialId)
            ->sum('quantity_consumed') ?? 0;
    }

    /**
     * Get required quantity for a material in a specific production
     */
    private function getRequiredQuantityForProduction($production, $materialId)
    {
        if ($production->version_id) {
            $ingredient = VersionIngredient::where('version_id', $production->version_id)
                ->where('raw_product_id', $materialId)
                ->where('is_active', 1)
                ->first();
            
            if ($ingredient) {
                $batchRatio = $production->no_of_quantity / ($production->formulationVersion->batch_size ?? 1);
                return $ingredient->quantity * $batchRatio;
            }
        } elseif ($production->formula_id) {
            $formulationItem = $production->formulation->formulationItems()
                ->where('raw_product_id', $materialId)
                ->where('is_active', 1)
                ->first();
            
            if ($formulationItem) {
                $batchRatio = $production->no_of_quantity / 1; // Default batch size of 1
                return $formulationItem->quantity * $batchRatio;
            }
        }
        
        return 0;
    }

    /**
     * Update production status with filling stage support (Task 8).
     * Enhanced version that handles filling stage material consumption and stock updates.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProductionStatusWithFilling(Request $request)
    {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'stage_id' => 'required|exists:pipeline_stages,id',
            'status' => 'required|string|in:pending,in_progress,quality_check,completed,cancelled',
            'progress' => 'nullable|numeric|min:0|max:100', // Add progress field validation
            'consumed_items' => 'nullable|array',
            'consumed_items.*.material_id' => 'required|exists:raw_products,id',
            'consumed_items.*.quantity' => 'required|numeric|min:0.0001',
            'consumed_items.*.is_packing_material' => 'nullable|boolean',
            'consumed_items.*.capacity_per_item' => 'nullable|numeric|min:0.01',
            'consumed_items.*.filling_calculations' => 'nullable|array',
            'consumed_items.*.filling_calculations.total_material_kg' => 'nullable|numeric',
            'consumed_items.*.filling_calculations.total_material_cost' => 'nullable|numeric',
            'consumed_items.*.filling_calculations.material_cost_per_item' => 'nullable|numeric',
            'consumed_items.*.filling_calculations.packaging_charge' => 'nullable|numeric',
            'consumed_items.*.filling_calculations.total_cost_per_item' => 'nullable|numeric',
            'consumed_items.*.filling_calculations.total_filling_cost' => 'nullable|numeric',
            'notes' => 'nullable|string|max:1000',
            'assigned_to_id' => 'nullable|exists:users,id',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $production = Production::findOrFail($request->production_id);
            $stage = PipelineStage::findOrFail($request->stage_id);

            // Find or create workflow for this stage
            $workflow = Workflow::where('source_type', Production::class)
                ->where('source_id', $production->id)
                ->where('pipeline_stage_id', $stage->id)
                ->first();

            if (!$workflow) {
                $workflow = Workflow::create([
                    'source_type' => Production::class,
                    'source_id' => $production->id,
                    'pipeline_stage_id' => $stage->id,
                    'status' => $request->status,
                    'assigned_to_id' => $request->assigned_to_id ?? auth()->id(),
                    'operator_note' => $request->notes,
                    'percentage_progress' => $request->progress ?? 0,
                ]);
            } else {
                $workflow->update([
                    'status' => $request->status,
                    'operator_note' => $request->notes,
                    'completed_by_id' => $request->status === 'completed' ? auth()->id() : null,
                    'percentage_progress' => $request->progress ?? $workflow->percentage_progress,
                ]);
            }

            // Check if this is a filling stage
            $isFillingStage = $stage->is_filling_stage ?? false;

            // Task 12: Validate filling stage requirements
            if ($isFillingStage) {
                $this->validateFillingStageRequirements($production, $stage, $request->consumed_items);
            }

            // Process consumed items
            if ($request->consumed_items && is_array($request->consumed_items)) {
                foreach ($request->consumed_items as $item) {
                    $materialId = $item['material_id'];
                    $quantity = $item['quantity'];
                    $isPackingMaterial = $item['is_packing_material'] ?? false;

                    // Create workflow item consumption
                    $consumption = WorkflowItemConsumption::create([
                        'workflow_id' => $workflow->id,
                        'raw_product_id' => $materialId,
                        'quantity_consumed' => $quantity,
                    ]);

                    // Reduce stock for consumed material (Task 10)
                    $this->reducePackingMaterialStock($materialId, $quantity);

                    // If this is a filling stage and packing material
                    if ($isFillingStage && $isPackingMaterial && isset($item['filling_calculations'])) {
                        $fillingCalc = $item['filling_calculations'];

                        // Create filling detail record
                        \App\Models\WorkflowFillingDetail::create([
                            'workflow_id' => $workflow->id,
                            'workflow_item_consumption_id' => $consumption->id,
                            'packaging_item_id' => $materialId,
                            'capacity_per_item' => $item['capacity_per_item'] ?? 0,
                            'items_used' => (int) $quantity,
                            'total_material_kg' => $fillingCalc['total_material_kg'] ?? 0,
                            'total_material_cost' => $fillingCalc['total_material_cost'] ?? 0,
                            'material_cost_per_item' => $fillingCalc['material_cost_per_item'] ?? 0,
                            'packaging_charge' => $fillingCalc['packaging_charge'] ?? 0,
                            'total_cost_per_item' => $fillingCalc['total_cost_per_item'] ?? 0,
                            'total_filling_cost' => $fillingCalc['total_filling_cost'] ?? 0,
                        ]);

                        // Create accounting entries for filling costs
                        $this->createFillingAccountingEntries(
                            $production,
                            $workflow,
                            $fillingCalc['total_filling_cost'] ?? 0
                        );
                    }
                }

                // If filling stage completed, update stock types (Task 10)
                if ($isFillingStage && $request->status === 'completed') {
                    $this->updateStockAfterFilling($production, $workflow, $request->consumed_items);
                }
            }

            // Update production status and current stage
            $production->update([
                'status' => $request->status,
                'current_stage_id' => $stage->id,
            ]);

            // Record activity
            $this->recordActivity(
                $production,
                "Production status updated to {$request->status}" . ($isFillingStage ? " (Filling Stage)" : ""),
                EventTypeEnum::STATUS_UPDATED->value
            );

            return [
                'workflow' => $workflow->load(['pipelineStage', 'assignedTo', 'completedBy', 'itemConsumptions', 'fillingDetails']),
                'production' => $production->load(['currentStage', 'pipeline']),
                'is_filling_stage' => $isFillingStage,
                'message' => 'Production status updated successfully' . ($isFillingStage ? ' with filling details' : ''),
            ];
        }, 'Production status updated successfully', 'Failed to update production status');
    }

    /**
     * Reduce packing material stock (Task 10).
     */
    private function reducePackingMaterialStock($materialId, $quantity)
    {
        $stock = ProductStock::where('raw_product_id', $materialId)
            ->where('stock_type', 'raw_product')
            ->first();

        if ($stock) {
            if ($stock->quantity < $quantity) {
                throw new \Exception("Insufficient stock for material ID: {$materialId}. Available: {$stock->quantity}, Required: {$quantity}");
            }

            $stock->decrement('quantity', $quantity);
        } else {
            throw new \Exception("Stock record not found for material ID: {$materialId}");
        }
    }

    /**
     * Update stock after filling stage completion (Task 10).
     * Moves produced goods to finished goods with packaging information.
     */
    private function updateStockAfterFilling($production, $workflow, $consumedItems)
    {
        $totalMaterialKg = 0;
        $totalPackagingItems = 0;
        $packagingType = null;

        // Get filling details to understand what was produced
        $fillingDetails = \App\Models\WorkflowFillingDetail::where('workflow_id', $workflow->id)->first();

        if ($fillingDetails) {
            $totalMaterialKg = $fillingDetails->total_material_kg;
            $totalPackagingItems = $fillingDetails->items_used;
            $packagingType = $fillingDetails->packagingItem->title ?? 'Unknown';
        }

        // Create or update finished goods stock
        $finishedStock = ProductStock::updateOrCreate(
            [
                'production_id' => $production->id,
                'stock_type' => 'finished_goods',
            ],
            [
                'quantity' => $totalMaterialKg,
                'unit_id' => 1, // kg
                'stock_status' => 'in_stock',
                'notes' => "Packaged in {$totalPackagingItems} {$packagingType} items",
                'batch_number' => $production->batch_number ?? null,
            ]
        );

        // Reduce or remove produced goods stock (moved to finished goods)
        $producedStock = ProductStock::where('production_id', $production->id)
            ->where('stock_type', 'produced_goods')
            ->first();

        if ($producedStock) {
            $producedStock->update([
                'quantity' => 0,
                'stock_status' => 'transferred',
                'notes' => 'Transferred to finished goods after filling',
            ]);
        }

        return $finishedStock;
    }

    /**
     * Create accounting entries for filling costs (Task 11).
     * Creates 3 journal entries:
     * 1. Material transfer to finished goods
     * 2. Packaging material consumption
     * 3. Total product cost (finished goods valuation)
     */
    private function createFillingAccountingEntries($production, $workflow, $totalFillingCost)
    {
        $fillingDetails = \App\Models\WorkflowFillingDetail::where('workflow_id', $workflow->id)->first();
        if (!$fillingDetails) {
            return;
        }

        $materialCost = $fillingDetails->total_material_cost;
        $packagingCost = $fillingDetails->packaging_charge * $fillingDetails->items_used;
        $batchRef = $production->batch_number ?? "PROD-{$production->id}";

        // Get accounting configurations
        $finishedGoodsConfig = \App\Models\Finance\AccountingConfiguration::where('name', 'finished_goods_inventory_account_id')->first();
        $producedGoodsConfig = \App\Models\Finance\AccountingConfiguration::where('name', 'produced_goods_inventory_account_id')->first();
        $packagingExpenseConfig = \App\Models\Finance\AccountingConfiguration::where('name', 'packaging_expense_account_id')->first();
        $packagingInventoryConfig = \App\Models\Finance\AccountingConfiguration::where('name', 'packaging_inventory_account_id')->first();
        $wipConfig = \App\Models\Finance\AccountingConfiguration::where('name', 'work_in_progress_account_id')->first();

        // Entry 1: Material transfer to finished goods
        if ($finishedGoodsConfig && $producedGoodsConfig) {
            $transactionNumber1 = generateTransactionNo();
            $narration1 = "Production {$batchRef} - Filling Stage: Materials transferred to finished goods";

            // Dr. Finished Goods Inventory
            $this->doAccountTransaction(
                $finishedGoodsConfig->account_id,
                'debit',
                $narration1,
                $materialCost,
                'production_filling_transfer',
                Production::class,
                $production->id,
                $transactionNumber1
            );

            // Cr. Produced Goods Account
            $this->doAccountTransaction(
                $producedGoodsConfig->account_id,
                'credit',
                $narration1,
                $materialCost,
                'production_filling_transfer',
                Production::class,
                $production->id,
                $transactionNumber1
            );
        }

        // Entry 2: Packaging material consumption
        if ($packagingExpenseConfig && $packagingInventoryConfig) {
            $transactionNumber2 = generateTransactionNo();
            $packagingName = $fillingDetails->packagingItem->title ?? 'items';
            $narration2 = "Production {$batchRef} - Filling Stage: Packaging materials consumed ({$fillingDetails->items_used} {$packagingName})";

            // Dr. Packaging Expense Account
            $this->doAccountTransaction(
                $packagingExpenseConfig->account_id,
                'debit',
                $narration2,
                $packagingCost,
                'production_filling_packaging',
                Production::class,
                $production->id,
                $transactionNumber2
            );

            // Cr. Inventory - Packaging Materials
            $this->doAccountTransaction(
                $packagingInventoryConfig->account_id,
                'credit',
                $narration2,
                $packagingCost,
                'production_filling_packaging',
                Production::class,
                $production->id,
                $transactionNumber2
            );
        }

        // Entry 3: Total product cost (finished goods valuation with packaging)
        if ($finishedGoodsConfig && $wipConfig) {
            $transactionNumber3 = generateTransactionNo();
            $narration3 = "Production {$batchRef} - Filling Stage: Finished goods valuation with packaging";

            // Dr. Finished Goods Inventory (total cost)
            $this->doAccountTransaction(
                $finishedGoodsConfig->account_id,
                'debit',
                $narration3,
                $totalFillingCost,
                'production_filling_valuation',
                Production::class,
                $production->id,
                $transactionNumber3
            );

            // Cr. Work in Progress
            $this->doAccountTransaction(
                $wipConfig->account_id,
                'credit',
                $narration3,
                $totalFillingCost,
                'production_filling_valuation',
                Production::class,
                $production->id,
                $transactionNumber3
            );
        }
    }

    /**
     * Validate filling stage requirements (Task 12).
     * Validates:
     * - Packing material stock availability
     * - Capacity per item matches (or allows override)
     * - Number of items is positive
     * - Previous stages are completed
     */
    private function validateFillingStageRequirements($production, $stage, $consumedItems)
    {
        // Validate previous stages are completed
        $previousStages = PipelineStage::where('pipeline_id', $stage->pipeline_id)
            ->where('order', '<', $stage->order)
            ->orderBy('order')
            ->get();

        foreach ($previousStages as $prevStage) {
            $prevWorkflow = Workflow::where('source_type', Production::class)
                ->where('source_id', $production->id)
                ->where('pipeline_stage_id', $prevStage->id)
                ->first();

            if (!$prevWorkflow || !in_array($prevWorkflow->status, ['completed', 'approved'])) {
                throw new \Exception("Cannot proceed to filling stage. Previous stage '{$prevStage->name}' (Order: {$prevStage->order}) is not completed.");
            }
        }

        // Validate consumed items
        if (!$consumedItems || !is_array($consumedItems)) {
            throw new \Exception("Consumed items are required for filling stage.");
        }

        foreach ($consumedItems as $item) {
            $materialId = $item['material_id'] ?? null;
            $quantity = $item['quantity'] ?? 0;
            $isPackingMaterial = $item['is_packing_material'] ?? false;
            $capacityPerItem = $item['capacity_per_item'] ?? 0;

            if (!$materialId) {
                throw new \Exception("Material ID is required for all consumed items.");
            }

            // Validate number of items is positive
            if ($quantity <= 0) {
                throw new \Exception("Quantity must be positive for material ID: {$materialId}");
            }

            // Validate packing material stock availability
            if ($isPackingMaterial) {
                $availableStock = $this->getCurrentStock($materialId);
                
                if ($availableStock < $quantity) {
                    $material = RawProduct::find($materialId);
                    $materialName = $material ? $material->title : "Material ID {$materialId}";
                    throw new \Exception("Insufficient packing material stock for {$materialName}. Available: {$availableStock}, Required: {$quantity}");
                }

                // Validate capacity per item (with warning if mismatch)
                if ($capacityPerItem > 0) {
                    $material = RawProduct::find($materialId);
                    $expectedCapacity = $material->retail_price ?? 0; // Assuming retail_price stores capacity

                    if ($expectedCapacity > 0 && abs($capacityPerItem - $expectedCapacity) > 0.01) {
                        // Log warning but don't throw exception (allows override)
                        Log::warning("Capacity mismatch for material ID {$materialId}. Expected: {$expectedCapacity}, Provided: {$capacityPerItem}");
                    }
                }
            }
        }

        return true;
    }
}