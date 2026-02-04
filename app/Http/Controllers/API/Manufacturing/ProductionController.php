<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Enums\EventTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Inventory\Unit;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\FormulationVersion;
use App\Models\Manufacturing\ProductAssembly;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductionStageConsumption;
use App\Models\Manufacturing\VersionIngredient;
use App\Models\Inventory\RawProduct;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Models\Warehouse\ProductStock;
use App\Models\Workflow;
use App\Models\WorkflowItemConsumption;
use App\Models\ItemConsumed;
use App\Models\StockTransaction;
use App\Models\Manufacturing\ProductionReserve;
use App\Http\Requests\Manufacturing\UpdateProductionStatusRequest;
use App\Traits\AccountTransactionTrait;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ProductionController extends BaseAPIController
{
    use AccountTransactionTrait;
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $data = [];
            $production = Production::query()
                ->where('generation_type', 'manual')
                ->with([
                    'productAssembly.category', 
                    'formulation.category',
                    'pipeline.stages',
                    'currentStage',
                    'workflows' => function($query) {
                        $query->with([
                            'pipelineStage', 
                            'assignedTo:id,name', 
                            'completedBy:id,name',
                            'itemConsumptions.rawProduct:id,title,item_code'
                        ])
                        ->orderBy('created_at', 'desc');
                    }
                ])
                ->get();
            
            foreach ($production as $item) {
                // Handle both productAssembly and formulation cases
                $category = null;
                $formulaName = null;
                $colorCode = null;
                
                if ($item->productAssembly) {
                    // Production based on product assembly
                    $category = optional($item->productAssembly->category)->name;
                    $formulaName = $item->productAssembly->formula_name." (".$item->productAssembly->formula_code.")";
                    $colorCode = optional($item->productAssembly)->colorCode;
                } elseif ($item->formulation) {
                    // Production based on formulation
                    $category = optional($item->formulation->category)->name;
                    $formulaName = $item->formulation->formula_name." (".$item->formulation->formula_code.")";
                    $colorCode = optional($item->formulation)->colorCode;
                }
                
                // Get current workflow status
                $currentWorkflow = $item->getCurrentWorkflowStatus();
                $workflowStatus = $currentWorkflow ? $currentWorkflow->status : $this->normalizeStatus($item->status);
                
                // Calculate pipeline progress
                $pipelineProgress = null;
                if ($item->pipeline && $item->currentStage) {
                    $allStages = $item->pipeline->stages()->orderBy('order')->get();
                    $currentStageIndex = $allStages->search(function ($stage) use ($item) {
                        return $stage->id === $item->current_stage_id;
                    });
                    
                    if ($currentStageIndex !== false) {
                        $pipelineProgress = [
                            'current_stage_position' => $currentStageIndex + 1,
                            'total_stages' => $allStages->count(),
                            'percentage' => round((($currentStageIndex + 1) / $allStages->count()) * 100, 2),
                            'stage_progress' => $currentWorkflow ? $currentWorkflow->percentage_progress : 0,
                        ];
                    }
                }
                
                // Prepare workflow data
                $workflowData = [
                    'current_status' => $workflowStatus,
                    'production_status' => $item->status,
                    'current_stage' => $item->currentStage ? [
                        'id' => $item->currentStage->id,
                        'name' => $item->currentStage->name,
                        'order' => $item->currentStage->order,
                        'probability' => $item->currentStage->probability,
                    ] : null,
                    'pipeline' => $item->pipeline ? [
                        'id' => $item->pipeline->id,
                        'name' => $item->pipeline->name,
                        'code' => $item->pipeline->code,
                    ] : null,
                    'progress' => $pipelineProgress,
                    'current_workflow' => $currentWorkflow ? [
                        'id' => $currentWorkflow->id,
                        'status' => $currentWorkflow->status,
                        'percentage_progress' => $currentWorkflow->percentage_progress,
                        'is_quality_checked' => $currentWorkflow->is_quality_checked_completed,
                        'assigned_to' => $currentWorkflow->assignedTo ? [
                            'id' => $currentWorkflow->assignedTo->id,
                            'name' => $currentWorkflow->assignedTo->name,
                        ] : null,
                        'completed_by' => $currentWorkflow->completedBy ? [
                            'id' => $currentWorkflow->completedBy->id,
                            'name' => $currentWorkflow->completedBy->name,
                        ] : null,
                        'operator_note' => $currentWorkflow->operator_note,
                        'created_at' => $currentWorkflow->created_at,
                        'updated_at' => $currentWorkflow->updated_at,
                    ] : null,
                    'workflow_history' => $item->workflows->map(function($workflow) {
                        return [
                            'id' => $workflow->id,
                            'status' => $workflow->status,
                            'stage' => $workflow->pipelineStage ? [
                                'id' => $workflow->pipelineStage->id,
                                'name' => $workflow->pipelineStage->name,
                                'order' => $workflow->pipelineStage->order,
                            ] : null,
                            'percentage_progress' => $workflow->percentage_progress,
                            'is_quality_checked' => $workflow->is_quality_checked_completed,
                            'assigned_to' => $workflow->assignedTo ? [
                                'id' => $workflow->assignedTo->id,
                                'name' => $workflow->assignedTo->name,
                            ] : null,
                            'completed_by' => $workflow->completedBy ? [
                                'id' => $workflow->completedBy->id,
                                'name' => $workflow->completedBy->name,
                            ] : null,
                            'operator_note' => $workflow->operator_note,
                            'consumed_items' => $workflow->itemConsumptions->map(function($consumption) {
                                return [
                                    'material_id' => $consumption->raw_product_id,
                                    'material_name' => $consumption->rawProduct ? $consumption->rawProduct->title : null,
                                    'item_code' => $consumption->rawProduct ? $consumption->rawProduct->item_code : null,
                                    'consumed_quantity' => $consumption->quantity_consumed,
                                    'is_extra' => $consumption->is_extra,
                                    'extra_note' => $consumption->extra_note,
                                ];
                            }),
                            'created_at' => $workflow->created_at,
                            'updated_at' => $workflow->updated_at,
                        ];
                    }),
                ];
                
                $data[] = [
                    'id' => $item->id,
                    'batch_number' => $item->batch_number,
                    'category' => $category,
                    'formula_name' => $formulaName,
                    'no_of_quantity' => $item->no_of_quantity,
                    'remaining_quantity' => $item->remaining_quantity,
                    'priority' => $item->priority,
                    'scheduled_date' => $item->scheduled_date,
                    'created_at' => $item->created_at,
                    'workflow' => $workflowData,
                    'color_code' => $colorCode,
                    'filling_completed_at' => $item->filling_completed_at,
                    'show_in_finished_goods' => $item->show_in_finished_goods,
                ];
            }

            return $data;
        }, 'Productions retrieved successfully', 'Failed to retrieve productions');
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
     * 
     * This method now implements the reserve system:
     * 1. Calculate all materials needed for batch size
     * 2. Check stock availability for all materials
     * 3. Create production record with is_stock_reserved = false initially
     * 4. Create production reserve entries for each material
     * 5. Deduct quantities from raw_products stock
     * 6. Create accounting transaction for reserved materials
     * 7. Update production record to mark stock reserved
     * 8. DO NOT create "Produced Goods" or "Inventory Finished Goods" transactions yet
     */
    public function store(Request $request)
    {
        // Validate the request - focus only on payload fields
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version_id' => 'required|exists:formulation_versions,id',
            'pipeline_id' => 'required|exists:pipelines,id',
            'batch_size' => 'required|numeric|min:0.000001',
            'priority' => 'required|string|in:low,medium,high',
            'scheduled_date' => 'required|date',
            'initiated_by' => 'required|exists:users,id',
            'notes' => 'nullable|string|max:1000',
            // Optional fields that may be needed for production creation
            'product_assembly_id' => 'nullable|exists:product_assemblies,id',
            'lab_reference' => 'nullable|string|max:255',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                // ===== STEP 1: Validate Accounting Configuration =====
                $rawMaterialAccount = AccountingConfiguration::query()
                    ->where('accounting_category', 'inventory')
                    ->where('name', 'raw_material_stock_accounting_id')
                    ->first();
                if (!$rawMaterialAccount) {
                    throw new \Exception('Please select an account for raw material stock.');
                }

                // Get the first stage of the selected pipeline
                $firstStage = PipelineStage::where('pipeline_id', $request->pipeline_id)
                    ->orderBy('order')
                    ->first();

                if (!$firstStage) {
                    throw new \Exception('No pipeline stages found for the selected pipeline.');
                }

                // ===== STEP 2: Get Formula Version and Calculate Materials Needed =====
                $formulaVersion = FormulationVersion::with(['ingredients.rawProduct', 'ingredients.unit'])
                    ->find($request->version_id);

                if (!$formulaVersion) {
                    throw new \Exception('Formula version not found.');
                }

                $batchSize = (float) $request->batch_size;
                $materialsNeeded = [];
                $totalReserveCost = 0;
                $insufficientStock = [];

                // Calculate materials needed based on formula ingredients
                foreach ($formulaVersion->ingredients as $ingredient) {
                    if (!$ingredient->rawProduct) {
                        continue;
                    }

                    // Calculate required quantity based on batch size
                    // Assuming ingredient quantity is per unit batch, scale by batch_size
                    $requiredQuantity = (float) $ingredient->quantity * $batchSize;
                    
                    // Get current stock for this raw product (raw material stock only)
                    $currentStock = ProductStock::query()
                        ->where('raw_product_id', $ingredient->raw_product_id)
                        ->where('stock_type', 'raw_product')
                        ->sum('quantity');

                    // Get unit price from raw product or ingredient
                    $unitPrice = (float) ($ingredient->rawProduct->opening_price ?? $ingredient->unit_price ?? 0);
                    $lineCost = $requiredQuantity * $unitPrice;

                    $materialsNeeded[] = [
                        'raw_product_id' => $ingredient->raw_product_id,
                        'raw_product' => $ingredient->rawProduct,
                        'required_quantity' => $requiredQuantity,
                        'unit' => $ingredient->unit ? $ingredient->unit->name : 'KG',
                        'unit_id' => $ingredient->unit_id,
                        'current_stock' => $currentStock,
                        'unit_price' => $unitPrice,
                        'line_cost' => $lineCost,
                        'sufficient_stock' => $currentStock >= $requiredQuantity,
                    ];

                    $totalReserveCost += $lineCost;

                    // Track insufficient stock
                    if ($currentStock < $requiredQuantity) {
                        $insufficientStock[] = [
                            'material_name' => $ingredient->rawProduct->title,
                            'item_code' => $ingredient->rawProduct->item_code,
                            'required' => $requiredQuantity,
                            'available' => $currentStock,
                            'shortage' => $requiredQuantity - $currentStock,
                        ];
                    }
                }

                // ===== STEP 3: Check Stock Availability =====
                if (!empty($insufficientStock)) {
                    $errorMessage = "Insufficient stock for the following materials:\n";
                    foreach ($insufficientStock as $item) {
                        $errorMessage .= "- {$item['material_name']} ({$item['item_code']}): Required {$item['required']}, Available {$item['available']}, Shortage {$item['shortage']}\n";
                    }
                    throw new \Exception($errorMessage);
                }

                // 📋 LOG: Production Initiation Started
                Log::info("=== PRODUCTION INITIATION STARTED ===", [
                    'user_id' => auth()->id(),
                    'batch_size' => $request->batch_size,
                    'formula_id' => $request->formula_id,
                    'version_id' => $request->version_id,
                    'pipeline_id' => $request->pipeline_id,
                    'product_assembly_id' => $request->product_assembly_id,
                    'priority' => $request->priority,
                    'scheduled_date' => $request->scheduled_date,
                    'initiated_by' => $request->initiated_by,
                    'materials_count' => count($materialsNeeded),
                    'total_reserve_cost' => $totalReserveCost
                ]);

                // ===== STEP 4: Create Production Record (is_stock_reserved = false initially) =====
                $production = new Production();
                $production->batch_number = generateCode('production')['production'];
                $production->no_of_quantity = $request->batch_size;
                $production->batch_size = $request->batch_size;
                // Use formula_id as product_assembly_id if product_assembly_id is not provided
                $production->product_assembly_id = $request->product_assembly_id ?? $request->formula_id ?? null;
                $production->lab_reference = $request->lab_reference;
                $production->formula_id = $request->formula_id;
                $production->version_id = $request->version_id;
                $production->pipeline_id = $request->pipeline_id;
                $production->current_stage_id = $firstStage->id;
                $production->status = StatusEnum::Pending->value;
                $production->priority = $request->priority;
                $production->scheduled_date = $request->scheduled_date;
                $production->initiated_by = $request->initiated_by;
                $production->notes = $request->notes;
                // Reserve tracking - initially false
                $production->is_stock_reserved = false;
                $production->show_in_finished_goods = false; // Important: Don't show until Produced Goods stage
                $production->save();

                // Create production quantity details
                $production->productionQuantityDetails()->create([
                    'total_quantity' => $production->no_of_quantity,
                    'remaining_quantity' => $production->no_of_quantity,
                    'used_quantity' => 0,
                ]);

                // 📋 LOG: Production Created Successfully
                Log::info("=== PRODUCTION CREATED SUCCESSFULLY ===", [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'initial_batch_size' => $production->batch_size,
                    'current_stage_id' => $production->current_stage_id,
                    'status' => $production->status,
                    'first_stage_name' => $firstStage->name,
                ]);

                // ===== STEP 5: Create Production Reserves and Deduct Stock =====
                $reserveEntries = [];
                foreach ($materialsNeeded as $material) {
                    // Create production reserve entry
                    $reserve = ProductionReserve::create([
                        'production_id' => $production->id,
                        'formula_id' => $request->formula_id,
                        'formula_version_id' => $request->version_id,
                        'pipeline_stage_id' => $firstStage->id,
                        'raw_product_id' => $material['raw_product_id'],
                        'reserved_quantity' => $material['required_quantity'],
                        'reserved_unit' => $material['unit'],
                        'consumed_quantity' => 0,
                        'status' => ProductionReserve::STATUS_RESERVED,
                        'reserved_at' => now(),
                    ]);

                    $reserveEntries[] = $reserve;

                    // Deduct from raw product stock
                    // Find and update product stock records (FIFO approach)
                    $remainingToDeduct = $material['required_quantity'];
                    $stockRecords = ProductStock::query()
                        ->where('raw_product_id', $material['raw_product_id'])
                        ->where('stock_type', 'raw_product')
                        ->where('quantity', '>', 0)
                        ->orderBy('created_at', 'asc') // FIFO
                        ->get();

                    foreach ($stockRecords as $stockRecord) {
                        if ($remainingToDeduct <= 0) break;

                        $deductAmount = min($stockRecord->quantity, $remainingToDeduct);
                        $stockRecord->quantity -= $deductAmount;
                        $stockRecord->save();

                        $remainingToDeduct -= $deductAmount;

                        Log::info("Stock deducted for reserve", [
                            'production_id' => $production->id,
                            'raw_product_id' => $material['raw_product_id'],
                            'stock_record_id' => $stockRecord->id,
                            'deducted' => $deductAmount,
                            'remaining_in_record' => $stockRecord->quantity,
                        ]);
                    }
                }

                // ===== STEP 6: NO Accounting Transaction at Reservation =====
                // ❌ REMOVED: Accounting entry during reservation was causing DOUBLE REDUCTION of Inventory - Items
                // Materials are only RESERVED here, not consumed yet
                // Accounting entry will be created in Produced Goods stage when materials are actually consumed
                //
                // Standard Manufacturing Accounting Flow:
                // 1. Production Initiation: NO accounting entry (materials reserved only)
                // 2. Produced Goods Stage: Debit Produced Goods, Credit Inventory - Items (materials consumed)
                // 3. Filling Stage: Debit Finished Goods, Credit Produced Goods (packaging complete)

                Log::info("Materials reserved - No accounting entry at reservation stage (will be created at Produced Goods stage)", [
                    'production_id' => $production->id,
                    'total_reserve_cost' => $totalReserveCost,
                    'reserves_count' => count($reserveEntries),
                    'accounting_note' => 'Accounting will be done when materials are consumed in Produced Goods stage'
                ]);

                // ===== STEP 7: Update Production Record to Mark Stock Reserved =====
                $production->is_stock_reserved = true;
                $production->stock_reserved_at = now();
                $production->save();

                Log::info("=== PRODUCTION RESERVE COMPLETED ===", [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'reserves_created' => count($reserveEntries),
                    'total_reserve_cost' => $totalReserveCost,
                    'is_stock_reserved' => true,
                    'show_in_finished_goods' => false,
                ]);

                // Return production with reserves
                return $production->load('reserves.rawProduct');
            },
            'Production created successfully with materials reserved',
            'Failed to create production'
        );
    }

    /**
     * Calculate production reserves before initiating production.
     * 
     * This endpoint is used to show a confirmation modal with:
     * - List of materials that will be reserved
     * - Current stock levels
     * - Warnings for insufficient stock
     * - Total cost of materials
     * - Whether production can proceed
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateProductionReserves(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version_id' => 'required|exists:formulation_versions,id',
            'batch_size' => 'required|numeric|min:0.000001',
            'pipeline_id' => 'required|exists:pipelines,id',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Get formula version with ingredients
            $formulaVersion = FormulationVersion::with(['ingredients.rawProduct', 'ingredients.unit', 'formulation'])
                ->find($request->version_id);

            if (!$formulaVersion) {
                throw new \Exception('Formula version not found.');
            }

            // Get formulation details
            $formulation = Formulation::with(['category', 'colorCode'])->find($request->formula_id);

            // Get pipeline and first stage
            $pipeline = Pipeline::with(['stages' => function($q) {
                $q->orderBy('order');
            }])->find($request->pipeline_id);

            $firstStage = $pipeline ? $pipeline->stages->first() : null;

            $batchSize = (float) $request->batch_size;
            $reserves = [];
            $totalCost = 0;
            $warnings = [];
            $canProceed = true;

            // Calculate materials needed based on formula ingredients
            foreach ($formulaVersion->ingredients as $ingredient) {
                if (!$ingredient->rawProduct) {
                    $warnings[] = [
                        'type' => 'missing_product',
                        'message' => "Ingredient with ID {$ingredient->id} has no associated raw product.",
                    ];
                    continue;
                }

                // Calculate required quantity based on batch size
                $requiredQuantity = (float) $ingredient->quantity * $batchSize;

                // Get current stock for this raw product (raw material stock only)
                $currentStock = ProductStock::query()
                    ->where('raw_product_id', $ingredient->raw_product_id)
                    ->where('stock_type', 'raw_product')
                    ->sum('quantity');

                // Get unit price using valuation method (same as other modules)
                $unitPrice = (float) getValuatedUnitPrice($ingredient->raw_product_id, 'opening_price');
                
                // Fallback chain: ingredient cost -> raw product opening_stock_unit_balance -> retail_price
                if ($unitPrice <= 0) {
                    $unitPrice = (float) ($ingredient->cost ?? 0);
                }
                if ($unitPrice <= 0) {
                    $unitPrice = (float) ($ingredient->rawProduct->opening_stock_unit_balance ?? 0);
                }
                if ($unitPrice <= 0) {
                    $unitPrice = (float) ($ingredient->rawProduct->retail_price ?? 0);
                }
                
                $lineCost = $requiredQuantity * $unitPrice;

                $hasSufficientStock = $currentStock >= $requiredQuantity;
                $shortage = $hasSufficientStock ? 0 : ($requiredQuantity - $currentStock);

                // Add to reserves list
                $reserves[] = [
                    'raw_product_id' => $ingredient->raw_product_id,
                    'item_code' => $ingredient->rawProduct->item_code,
                    'material_name' => $ingredient->rawProduct->title,
                    'required_quantity' => round($requiredQuantity, 4),
                    'unit' => $ingredient->unit ? $ingredient->unit->name : 'KG',
                    'unit_id' => $ingredient->unit_id,
                    'current_stock' => round($currentStock, 4),
                    'unit_price' => round($unitPrice, 2),
                    'line_cost' => round($lineCost, 2),
                    'has_sufficient_stock' => $hasSufficientStock,
                    'shortage' => round($shortage, 4),
                    'stock_after_reserve' => round(max(0, $currentStock - $requiredQuantity), 4),
                ];

                $totalCost += $lineCost;

                // Track insufficient stock as warnings
                if (!$hasSufficientStock) {
                    $canProceed = false;
                    $warnings[] = [
                        'type' => 'insufficient_stock',
                        'material_name' => $ingredient->rawProduct->title,
                        'item_code' => $ingredient->rawProduct->item_code,
                        'required' => round($requiredQuantity, 4),
                        'available' => round($currentStock, 4),
                        'shortage' => round($shortage, 4),
                        'message' => "Insufficient stock for {$ingredient->rawProduct->title}: Required " . 
                                     round($requiredQuantity, 4) . ", Available " . round($currentStock, 4) . 
                                     ", Shortage " . round($shortage, 4),
                    ];
                }
            }

            // Build response
            return [
                'formula' => [
                    'id' => $formulation->id,
                    'name' => $formulation->formula_name,
                    'code' => $formulation->formula_code,
                    'category' => $formulation->category ? $formulation->category->name : null,
                    'color_code' => $formulation->colorCode ? [
                        'id' => $formulation->colorCode->id,
                        'name' => $formulation->colorCode->name,
                        'hex_code' => $formulation->colorCode->hex_code,
                    ] : null,
                ],
                'version' => [
                    'id' => $formulaVersion->id,
                    'version_number' => $formulaVersion->version_number,
                    'is_current' => $formulaVersion->is_current,
                    'is_approved' => $formulaVersion->is_approved,
                ],
                'pipeline' => [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'first_stage' => $firstStage ? [
                        'id' => $firstStage->id,
                        'name' => $firstStage->name,
                        'order' => $firstStage->order,
                    ] : null,
                    'total_stages' => $pipeline->stages->count(),
                ],
                'batch_size' => $batchSize,
                'reserves' => $reserves,
                'summary' => [
                    'total_materials' => count($reserves),
                    'materials_with_sufficient_stock' => collect($reserves)->where('has_sufficient_stock', true)->count(),
                    'materials_with_insufficient_stock' => collect($reserves)->where('has_sufficient_stock', false)->count(),
                    'total_cost' => round($totalCost, 2),
                ],
                'warnings' => $warnings,
                'can_proceed' => $canProceed,
            ];
        }, 'Production reserves calculated successfully', 'Failed to calculate production reserves');
    }

    /**
     * Display the specified resource.
     */
    public function show(Production $production)
    {
        return $this->doDBTransaction(function () use ($production) {
            $productionData = Production::with([
                // Basic relationships
                'productAssembly.colorCode',
                'productAssembly.category',
                'productionItems.product',
                'productionItems.unit',
                
                // Formulation details
                'formulation',
                'formulationVersion.ingredients.product',
                'formulationVersion.ingredients.unit',
                
                // Pipeline and stages
                'pipeline.stages',
                'currentStage',
                
                // Workflow information
                'workflows.pipelineStage',
                'workflows.assignedTo',
                'workflows.completedBy',
                
                // Additional production details
                'productionQuantityDetails',
                'wastage',
                'filling' => function($query) {
                    Log::info('Filling relationship query before fix', [
                        'sql' => $query->toSql(),
                        'bindings' => $query->getBindings()
                    ]);
                    // Remove global scopes to avoid ambiguous branch_id
                    $query->withoutGlobalScopes()
                          ->select('fillings.*');
                    Log::info('Filling relationship query after fix', [
                        'sql' => $query->toSql(),
                        'bindings' => $query->getBindings()
                    ]);
                }
            ])->find($production->id);

            // Add computed fields
            if ($productionData) {
                $productionData->current_workflow_status = $productionData->getCurrentWorkflowStatus();
                $productionData->workflow_history = $productionData->getWorkflowHistory();
                $productionData->current_stage_progress = $productionData->getCurrentStageProgress();
                $productionData->can_reverse_status = $productionData->canReverseStatus();
                
                // Add pipeline stages with their order
                if ($productionData->pipeline) {
                    $productionData->pipeline_stages_ordered = $productionData->pipeline->stages()
                        ->orderBy('order')
                        ->get();
                }
            }

            return $productionData;
        }, 'Production retrieved successfully', 'Failed to retrieve production');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Production $production)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Production $production)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Production $production)
    {
        //
    }

    /**
     * Restart a completed production with a new batch number.
     * 
     * This endpoint creates a new production based on a completed production,
     * cloning the formula, pipeline, and other configuration details but
     * NOT copying material consumption or stock movements.
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function restartProduction(Request $request)
    {
        // Validate the request
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'batch_size' => 'required|numeric|min:0.000001',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Find the original production
            $originalProduction = Production::with([
                'formulation',
                'formulationVersion.ingredients.rawProduct',
                'formulationVersion.ingredients.unit',
                'pipeline.stages'
            ])->findOrFail($request->production_id);

            // Validate production is completed
            if ($originalProduction->status !== StatusEnum::Completed->value) {
                throw new \Exception('Only completed productions can be restarted. Current status: ' . $originalProduction->status);
            }

            // Get the first stage of the pipeline
            $firstStage = PipelineStage::where('pipeline_id', $originalProduction->pipeline_id)
                ->orderBy('order')
                ->first();

            if (!$firstStage) {
                throw new \Exception('No pipeline stages found for this production pipeline.');
            }

            // Create new production by cloning the original
            $newProduction = new Production();
            // Generate unique batch number with restart suffix to avoid duplicates
            $batchNumber = 'BATCH-' . date('Ymd') . '-RESTART-' . str_pad(
                Production::whereDate('created_at', today())->count() + 1,
                4,
                '0',
                STR_PAD_LEFT
            );
            $newProduction->batch_number = $batchNumber;
            $newProduction->company_id = $originalProduction->company_id;
            $newProduction->branch_id = $originalProduction->branch_id;
            $newProduction->generation_type = $originalProduction->generation_type;
            
            // Use the new batch size from request
            $newProduction->no_of_quantity = $request->batch_size;
            $newProduction->batch_size = $request->batch_size;
            
            // Clone configuration fields
            $newProduction->product_assembly_id = $originalProduction->product_assembly_id;
            $newProduction->lab_reference = $originalProduction->lab_reference;
            $newProduction->formula_id = $originalProduction->formula_id;
            $newProduction->version_id = $originalProduction->version_id;
            $newProduction->pipeline_id = $originalProduction->pipeline_id;
            $newProduction->priority = $originalProduction->priority;
            
            // Set to first stage and in_progress status
            $newProduction->current_stage_id = $firstStage->id;
            $newProduction->status = StatusEnum::InProgress->value;
            
            // Set scheduled date to today if not specified
            $newProduction->scheduled_date = now()->toDateString();
            $newProduction->initiated_by = $originalProduction->initiated_by ?? auth()->id();
            $newProduction->notes = 'Restarted from production #' . $originalProduction->id . ' (Batch: ' . $originalProduction->batch_number . ')';
            $newProduction->is_active = true;
            
            $newProduction->save();

            // Create production quantity details
            $newProduction->productionQuantityDetails()->create([
                'total_quantity' => $newProduction->no_of_quantity,
                'remaining_quantity' => $newProduction->no_of_quantity,
                'used_quantity' => 0,
            ]);

            // Initialize workflow at first stage with in_progress status
            $workflow = Workflow::create([
                'source_type' => Production::class,
                'source_id' => $newProduction->id,
                'pipeline_stage_id' => $firstStage->id,
                'status' => 'in_progress',
                'assigned_to_id' => $newProduction->initiated_by,
                'percentage_progress' => 0,
                'is_quality_checked_completed' => false,
                'operator_note' => 'Production restarted',
            ]);

            // NEW: Process stock movements and account transactions for restarted production
            $stockTransactionsCreated = [];
            $accountTransactionsCreated = [];
            $totalMaterialCost = 0;
            $materialsCount = 0;

            // Get the formula ingredients to calculate material consumption
            if ($newProduction->formulation && $newProduction->formulationVersion) {
                $ingredients = $newProduction->formulationVersion->ingredients;
                
                foreach ($ingredients as $ingredient) {
                    $materialId = $ingredient->raw_product_id;
                    $materialName = $ingredient->rawProduct ? $ingredient->rawProduct->title : 'Unknown Material';
                    
                    // Prevent division by zero - if formulation batch_size is 0, use the ingredient quantity directly
                    $formulationBatchSize = $newProduction->formulationVersion->batch_size ?? 1;
                    if ($formulationBatchSize == 0) {
                        $quantity = $ingredient->quantity; // Use base quantity if batch_size is 0
                    } else {
                        $quantity = $ingredient->quantity * ($request->batch_size / $formulationBatchSize);
                    }
                    
                    $unit = $ingredient->unit ? $ingredient->unit->name : 'kg';
                    
                    // Get material cost and current stock
                    $materialCost = 0;
                    $currentStock = 0;
                    $material = RawProduct::withoutGlobalScopes()->find($materialId);
                    if ($material) {
                        $materialCost = $material->value_per_unit ?? 0;
                        $currentStock = ProductStock::where('raw_product_id', $materialId)
                            ->where('company_id', auth()->user()->company_id ?? null)
                            ->where('branch_id', auth()->user()->branch_id ?? null)
                            ->sum('quantity');
                    }
                    
                    $totalCost = $materialCost * $quantity;
                    $remainingStock = $currentStock - $quantity;
                    
                    // Create stock transaction
                    $stockTransaction = StockTransaction::create([
                        'production_id' => $newProduction->id,
                        'stage_id' => $firstStage->id,
                        'stock_type' => 'raw_material',
                        'product_id' => $materialId,
                        'quantity_change' => -$quantity, // Negative for consumption
                        'transaction_date' => now()->toDateString(),
                        'narration' => "Material consumption for restarted production batch {$batchNumber}: {$materialName} ({$quantity} {$unit})",
                    ]);
                    
                    // Create ItemConsumed record for cost calculation
                    ItemConsumed::create([
                        'production_id' => $newProduction->id,
                        'workflow_id' => $workflow->id,
                        'material_id' => $materialId,
                        'stage_id' => $firstStage->id,
                        'consumed_by' => $newProduction->initiated_by,
                        'consumed_quantity' => $quantity,
                        'unit' => $unit,
                        'is_formula_item' => true,
                        'consumed_at' => now(),
                        'notes' => 'Consumed during production restart',
                    ]);
                    
                    $stockTransactionsCreated[] = [
                        'id' => $stockTransaction->id,
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'quantity_consumed' => $quantity,
                        'unit' => $unit,
                        'remaining_stock' => round($remainingStock, 2),
                        'transaction_date' => $stockTransaction->transaction_date,
                    ];
                    
                    // REMOVED: COGS accounting transaction during production
                    // Raw material COGS should only be recorded when goods are SOLD, not during production
                    // The stock transaction above already tracks the material consumption
                    // Accounting entry for COGS will be created during sale invoice processing
                    /*
                    $cogsAccount = $this->getCOGSAccount();
                    if ($cogsAccount && $totalCost > 0) {
                        $transactionCode = generateCode('account_transaction')['account_transaction'];
                        $accountTransaction = \App\Models\Finance\AccountTransaction::create([
                            'company_id' => auth()->user()->company_id,
                            'branch_id' => auth()->user()->branch_id,
                            'account_id' => $cogsAccount->id,
                            'type' => 'debit',
                            'amount' => $totalCost,
                            'transaction_through' => 'production',
                            'source_type' => Production::class,
                            'source_id' => $newProduction->id,
                            'transaction_code' => $transactionCode,
                            'description' => "Material cost for restarted production batch {$batchNumber}: {$materialName} ({$quantity} {$unit})",
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                        
                        $accountTransactionsCreated[] = [
                            'transaction_id' => $transactionCode,
                            'material_name' => $materialName,
                            'amount' => round($totalCost, 2),
                            'description' => "Material cost for restarted production batch {$batchNumber}: {$materialName}",
                        ];
                    }
                    */
                    
                    $totalMaterialCost += $totalCost;
                    $materialsCount++;
                    
                    // Deduct stock from ProductStock
                    if ($material) {
                        ProductStock::where('raw_product_id', $materialId)
                            ->where('company_id', auth()->user()->company_id ?? null)
                            ->where('branch_id', auth()->user()->branch_id ?? null)
                            ->decrement('quantity', $quantity);
                    }
                }
            }

            // Load relationships for response
            $newProduction->load([
                'formulation.category',
                'formulation.colorCode',
                'formulationVersion',
                'pipeline.stages',
                'currentStage',
                'workflows.pipelineStage',
                'workflows.assignedTo',
                'productionQuantityDetails'
            ]);

            // Prepare workflow data for response
            $currentWorkflow = $newProduction->getCurrentWorkflowStatus();
            $workflowStatus = $currentWorkflow ? $currentWorkflow->status : $this->normalizeStatus($newProduction->status);
            
            // Calculate pipeline progress
            $pipelineProgress = null;
            if ($newProduction->pipeline && $newProduction->currentStage) {
                $allStages = $newProduction->pipeline->stages()->orderBy('order')->get();
                $currentStageIndex = $allStages->search(function ($stage) use ($newProduction) {
                    return $stage->id === $newProduction->current_stage_id;
                });
                
                if ($currentStageIndex !== false) {
                    $pipelineProgress = [
                        'current_stage_position' => $currentStageIndex + 1,
                        'total_stages' => $allStages->count(),
                        'percentage' => round((($currentStageIndex + 1) / $allStages->count()) * 100, 2),
                        'stage_progress' => $currentWorkflow ? $currentWorkflow->percentage_progress : 0,
                    ];
                }
            }

            // Format response data
            $responseData = [
                'id' => $newProduction->id,
                'batch_number' => $newProduction->batch_number,
                'formula_id' => $newProduction->formula_id,
                'formula_name' => $newProduction->formulation ? $newProduction->formulation->name : null,
                'formula_code' => $newProduction->formulation ? $newProduction->formulation->formula_code : null,
                'batch_size' => $newProduction->batch_size,
                'no_of_quantity' => $newProduction->no_of_quantity,
                'status' => $newProduction->status,
                'priority' => $newProduction->priority,
                'scheduled_date' => $newProduction->scheduled_date,
                'current_stage_id' => $newProduction->current_stage_id,
                'pipeline_id' => $newProduction->pipeline_id,
                'version_id' => $newProduction->version_id,
                'product_assembly_id' => $newProduction->product_assembly_id,
                'lab_reference' => $newProduction->lab_reference,
                'notes' => $newProduction->notes,
                'created_at' => $newProduction->created_at,
                'workflow' => [
                    'current_status' => $workflowStatus,
                    'production_status' => $newProduction->status,
                    'current_stage' => $newProduction->currentStage ? [
                        'id' => $newProduction->currentStage->id,
                        'name' => $newProduction->currentStage->name,
                        'order' => $newProduction->currentStage->order,
                        'probability' => $newProduction->currentStage->probability,
                    ] : null,
                    'pipeline' => $newProduction->pipeline ? [
                        'id' => $newProduction->pipeline->id,
                        'name' => $newProduction->pipeline->name,
                        'code' => $newProduction->pipeline->code,
                    ] : null,
                    'progress' => $pipelineProgress,
                    'current_workflow' => $currentWorkflow ? [
                        'id' => $currentWorkflow->id,
                        'status' => $currentWorkflow->status,
                        'percentage_progress' => $currentWorkflow->percentage_progress,
                        'is_quality_checked' => $currentWorkflow->is_quality_checked_completed,
                        'assigned_to' => $currentWorkflow->assignedTo ? [
                            'id' => $currentWorkflow->assignedTo->id,
                            'name' => $currentWorkflow->assignedTo->name,
                        ] : null,
                        'operator_note' => $currentWorkflow->operator_note,
                        'created_at' => $currentWorkflow->created_at,
                        'updated_at' => $currentWorkflow->updated_at,
                    ] : null,
                ],
                // NEW: Add stock movements and account transactions to response
                'stock_movements_created' => $stockTransactionsCreated,
                'account_transactions_created' => $accountTransactionsCreated,
                'total_material_cost' => round($totalMaterialCost, 2),
                'materials_consumed' => $materialsCount,
            ];

            return $responseData;
        }, 'Production restarted successfully', 'Failed to restart production');
    }

    public function productionItems(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $productions = Production::query()->whereIn('id', $request->ids)->get();
            $items = [];
            foreach ($productions as $production) {
                $items = [
                    ...$items,
                    ...$production->productionItems()->with(['production', 'product', 'unit'])->get()
                ];
            }
            return $items;
        }, 'Production items retrieved successfully', 'Failed to retrieve production items');
    }

    public function pendingProductions(ProductAssembly $productAssembly)
    {
        return $this->doDBTransaction(function () use ($productAssembly) {
            return Production::query()
                ->with(['productAssembly', 'productionItems.product', 'productionItems.unit', 'wastage', 'productionQuantityDetails'])
                ->where('product_assembly_id', $productAssembly->id)
                ->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
                ->get();
        }, 'Pending productions retrieved successfully', 'Failed to retrieve pending productions');
    }

    private function calculateBatchUsage($productions, $filledQuantity, $batchUsageOrder)
    {
        $batchCalculations = [];

        // Sort the productions based on the batch usage order
        if ($batchUsageOrder === 'first-in-first-out') {
            $productions = $productions->sortBy('created_at');
        } else {
            $productions = $productions->sortByDesc('created_at');
        }

        foreach ($productions as $production) {
            $productionQuantity = $production->productionItems->sum('required_quantity');
            $wastedQuantity = $production->wastage->sum('no_of_quantity');
            $effectiveQuantity = $productionQuantity - $wastedQuantity;

            if ($filledQuantity <= 0) {
                break;
            }

            $usedQuantity = min($filledQuantity, $effectiveQuantity);
            $remainingQuantity = $effectiveQuantity - $usedQuantity;

            $batchCalculations[] = [
                'batch_number' => $production->batch_number,
                'quantity' => $productionQuantity,
                'used' => $usedQuantity,
                'remaining' => $remainingQuantity,
                'created_at' => $production->created_at,
            ];

            $filledQuantity -= $usedQuantity;
        }

        return $batchCalculations;
    }

    /**
     * Print production with comprehensive details
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function printProduction(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $productions = Production::with([
                'productAssembly', 
                'productionItems.product', 
                'productionItems.unit',
                'formulation',
                'formulationVersion',
                'pipeline',
                'currentStage',
                'createdBy',
                'updatedBy'
            ])
                ->where('id', $request->ids)
                ->get();
            
            // Enhance each production with comprehensive details
            $enhancedProductions = $productions->map(function ($production) {
                // Get formulation details
                $formulation = $production->formulation;
                $productAssembly = $production->productAssembly;
                
                // Determine product name
                $productName = $formulation ? $formulation->formula_name : 
                             ($productAssembly ? $productAssembly->title : 'Unknown Product');
                
                // Get production stages with workflows
                $stages = $this->getProductionStages($production->id);
                
                // Get consumed materials with costs
                $consumedMaterials = $this->getConsumedMaterials($production->id);
                
                // Calculate production costs
                $productionCosts = $this->calculateProductionCost($production->id);
                
                // Get stock information
                $stockInfo = $this->getProductionStockInfo($production->id);
                
                // Get filling/packaging details if applicable
                $fillingDetails = $this->getFillingDetailsForPrint($production->id);
                
                // Add all enhanced details to production using array access to avoid linter errors
                $productionArray = $production->toArray();
                $productionArray['product_name'] = $productName;
                $productionArray['stages'] = $stages;
                $productionArray['consumed_materials'] = $consumedMaterials;
                $productionArray['cost_breakdown'] = $productionCosts;
                $productionArray['stock_info'] = $stockInfo;
                $productionArray['filling_details'] = $fillingDetails;
                
                // Add calculated fields
                $productionArray['total_material_cost'] = $productionCosts['total_cost'] ?? 0;
                $productionArray['unit_cost'] = $productionCosts['unit_cost'] ?? 0;
                $productionArray['total_consumed_quantity'] = $consumedMaterials->sum('consumed_quantity');
                $productionArray['completion_percentage'] = $this->calculateCompletionPercentage($production->id);
                
                return (object) $productionArray;
            });
            
            if ($request->type === 'label') {
                $message = 'Production Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Production Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            // Record activity using original Production models (not the enhanced stdClass objects)
            foreach ($productions as $production) {
                $this->recordActivity($production, $message, $event);
            }

            return $enhancedProductions;
        }, 'Production printed successfully', 'Failed to print production');
    }

    public function getProductionByProductAssembly(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return Production::with(['productAssembly', 'productionItems.product', 'productionItems.unit'])
                ->where('product_assembly_id', $request->product_assembly_id)
                ->get();
        }, 'Production retrieved successfully', 'Failed to retrieve production');
    }

    public function remainingProductions()
    {
        return $this->doDBTransaction(function () {
            $productions = Production::with(['productAssembly', 'productionItems.product', 'productionItems.unit'])->get();
            $productionWithQuantity = [];

            foreach ($productions as $production) {
                $totalRequiredQuantity = $production->productionItems->sum('required_quantity');
                $wastage = $production->wastage->sum('no_of_quantity');
                $fillings = $production->filling->fillingCalculations->sum('filling_quantity');
                $productionWithQuantity[] = $production;
            }
            return $productions;
        }, 'Remaining productions retrieved successfully', 'Failed to retrieve remaining productions');
    }

    /**
     * Get active (non-archived) formulas for dropdown
     */
    public function getActiveFormulas()
    {
        return $this->doDBTransaction(function () {
            return Formulation::active()
                ->with(['category', 'colorCode'])
                ->select('id', 'name', 'formula_code', 'category_id', 'color_code_id', 'base_color')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($formulation) {
                    return [
                        'id' => $formulation->id,
                        'name' => $formulation->name,
                        'formula_code' => $formulation->formula_code,
                        'display_name' => $formulation->name . ' (' . $formulation->formula_code . ')',
                        'category' => $formulation->category?->name,
                        'color_code' => $formulation->colorCode?->name,
                        'base_color' => $formulation->base_color,
                    ];
                });
        }, 'Active formulas retrieved successfully', 'Failed to retrieve active formulas');
    }

    /**
     * Get formula versions by formula_id
     */
    public function getFormulaVersions(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            return FormulationVersion::where('formulation_id', $request->formula_id)
                ->where('is_approved', true)
                ->with(['cost'])
                ->select('id', 'formulation_id', 'version_number', 'version_type', 'is_current', 'change_summary', 'approved_at')
                ->orderByDesc('is_current')
                ->orderByDesc('created_at')
                ->get()
                ->map(function ($version) {
                    return [
                        'id' => $version->id,
                        'formulation_id' => $version->formulation_id,
                        'version_number' => $version->version_number,
                        'version_type' => $version->version_type,
                        'is_current' => $version->is_current,
                        'change_summary' => $version->change_summary,
                        'approved_at' => $version->approved_at,
                        'display_name' => 'v' . $version->version_number . ($version->is_current ? ' (Current)' : ''),
                        'total_cost' => $version->cost?->total_cost ?? 0,
                    ];
                });
        }, 'Formula versions retrieved successfully', 'Failed to retrieve formula versions');
    }

    /**
     * Get available production pipelines
     */
    public function getProductionPipelines()
    {
        return $this->doDBTransaction(function () {
            return Pipeline::active()
                ->byModel('production')
                ->with(['stages' => function ($query) {
                    $query->orderBy('order');
                }])
                ->select('id', 'code', 'name', 'description', 'is_default')
                ->orderBy('is_default', 'desc')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($pipeline) {
                    return [
                        'id' => $pipeline->id,
                        'code' => $pipeline->code,
                        'name' => $pipeline->name,
                        'description' => $pipeline->description,
                        'is_default' => $pipeline->is_default,
                        'display_name' => $pipeline->name . ' (' . $pipeline->code . ')',
                        'stages_count' => $pipeline->stages->count(),
                        'stages' => $pipeline->stages->map(function ($stage) {
                            return [
                                'id' => $stage->id,
                                'name' => $stage->name,
                                'order' => $stage->order,
                                'probability' => $stage->probability,
                            ];
                        }),
                    ];
                });
        }, 'Production pipelines retrieved successfully', 'Failed to retrieve production pipelines');
    }

    /**
     * Get employees for assignment
     */
    public function getEmployeesForAssignment()
    {
        return $this->doDBTransaction(function () {
            return User::whereHas('roles', function ($query) {
                $query->whereIn('name', ['production_manager', 'production_operator', 'quality_controller', 'supervisor']);
            })
                ->orWhere('is_admin', true)
                ->select('id', 'name', 'email', 'employee_id')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'employee_id' => $user->employee_id,
                        'display_name' => $user->name . ($user->employee_id ? ' (' . $user->employee_id . ')' : ''),
                    ];
                });
        }, 'Employees retrieved successfully', 'Failed to retrieve employees');
    }

    /**
     * Update production status with comprehensive validation and logging
     */
    public function updateProductionStatus(Request $request, $id)
    {
        $request->validate([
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
        ]);

        return $this->doDBTransaction(function () use ($request, $id) {
            // Find production manually to handle cases where route model binding fails
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }

            // Load production with relationships
            $production->load(['currentStage', 'pipeline', 'workflows']);
            
            // Get current workflow status
            $currentWorkflow = $production->getCurrentWorkflowStatus();
            $currentStatus = $currentWorkflow ? $currentWorkflow->status : $this->normalizeStatus($production->status);
            
            // 🔓 TEMPORARY REMOVAL: Status validation disabled to allow all status changes
            // Users can now change to any status without validation restrictions
            // TODO: Re-enable this validation when proper workflow testing is complete
            
            // Validate status transition using the same logic as getAllowedStatuses
            // $allowedStatuses = $this->getAllowedStatusesForCurrentState($currentStatus, $production->currentStage);
            // $allowedStatusValues = array_column($allowedStatuses, 'status');
            
            // if (!in_array($request->status, $allowedStatusValues)) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'Invalid status transition',
            //         'error' => "Cannot transition from '{$currentStatus}' to '{$request->status}'. Allowed statuses: " . implode(', ', $allowedStatusValues),
            //         'allowed_statuses' => $allowedStatusValues,
            //     ], 422);
            // }
            
            Log::info("Status validation bypassed - allowing all status transitions", [
                'production_id' => $production->id,
                'current_status' => $currentStatus,
                'requested_status' => $request->status,
                'bypass_reason' => 'Temporary development/testing mode'
            ]);

            // Validate employee IDs if provided
            if ($request->assigned_to) {
                $assignedUser = User::find($request->assigned_to);
                if (!$assignedUser || !$assignedUser->is_active) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid assigned employee',
                        'error' => 'Employee ID ' . $request->assigned_to . ' does not exist or is not active',
                    ], 422);
                }
            }

            if ($request->completed_by) {
                $completedUser = User::find($request->completed_by);
                if (!$completedUser || !$completedUser->is_active) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid completed by employee',
                        'error' => 'Employee ID ' . $request->completed_by . ' does not exist or is not active',
                    ], 422);
                }
            }

            // Validate material consumption if provided
            if ($request->selected_material && $request->consumed_quantity) {
                $materialValidation = $this->validateMaterialConsumption($request->selected_material, $request->consumed_quantity, $production);
                if (!$materialValidation['valid']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Material consumption validation failed',
                        'error' => $materialValidation['error'],
                    ], 422);
                }
            }

            // Determine new stage ID - prioritize stage_id over current_stage name
            $newStageId = $production->current_stage_id;
            
            if ($request->stage_id) {
                // Use stage_id directly if provided
                $stage = PipelineStage::where('id', $request->stage_id)
                    ->where('pipeline_id', $production->pipeline_id)
                    ->first();
                
                if ($stage) {
                    $newStageId = $stage->id;
                    Log::info("Stage ID validated successfully", [
                        'production_id' => $production->id,
                        'requested_stage_id' => $request->stage_id,
                        'stage_name' => $stage->name,
                        'pipeline_id' => $production->pipeline_id
                    ]);
                } else {
                    // Log the validation failure for debugging
                    Log::error("Stage validation failed", [
                        'production_id' => $production->id,
                        'requested_stage_id' => $request->stage_id,
                        'production_pipeline_id' => $production->pipeline_id,
                        'all_stages_in_pipeline' => PipelineStage::where('pipeline_id', $production->pipeline_id)->pluck('id', 'name')->toArray()
                    ]);
                    
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid stage',
                        'error' => "Stage ID {$request->stage_id} does not belong to this production's pipeline (Pipeline ID: {$production->pipeline_id})",
                        'debug' => [
                            'requested_stage_id' => $request->stage_id,
                            'production_pipeline_id' => $production->pipeline_id,
                            'available_stages' => PipelineStage::where('pipeline_id', $production->pipeline_id)->pluck('name', 'id')->toArray()
                        ]
                    ], 422);
                }
            } elseif ($request->current_stage) {
                // Fallback: Find stage by name if only current_stage is provided
                $stage = PipelineStage::where('name', $request->current_stage)
                    ->where('pipeline_id', $production->pipeline_id)
                    ->first();
                
                if ($stage) {
                    $newStageId = $stage->id;
                }
            }

            // Update production
            $production->update([
                'status' => $this->denormalizeStatus($request->status), // Convert back to StatusEnum format
                'current_stage_id' => $newStageId,
            ]);

            // Reload the currentStage relationship to reflect the updated stage
            $production->load('currentStage');

            // Create or update workflow
            $workflow = Workflow::updateOrCreate(
                [
                    'source_id' => $production->id,
                    'source_type' => Production::class,
                    'pipeline_stage_id' => $newStageId,
                ],
                [
                    'status' => $request->status,
                    'assigned_to_id' => $request->assigned_to,
                    'completed_by_id' => $request->completed_by,
                    'percentage_progress' => $request->progress ?? 0,
                    'is_quality_checked_completed' => $request->quality_check ?? false,
                    'operator_note' => $request->operator_notes,
                ]
            );

            // Log material consumption if provided
            if ($request->selected_material && $request->consumed_quantity) {
                $this->logMaterialConsumption($workflow, $request->selected_material, $request->consumed_quantity);
            }

            // 📋 LOG: Stage Update Started
            Log::info("=== PRODUCTION STAGE UPDATE STARTED ===", [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'workflow_id' => $workflow->id,
                'previous_stage_id' => $production->current_stage_id,
                'new_stage_id' => $newStageId,
                'stage_name' => $stage?->name ?? 'Unknown',
                'status' => $request->status,
                'assigned_to' => $request->assigned_to,
                'completed_by' => $request->completed_by,
                'progress' => $request->progress ?? 0,
                'consumed_items_count' => is_array($request->consumed_items) ? count($request->consumed_items) : 0
            ]);

            // Process consumed items array if provided
            $stockDeductionInfo = ['any_stock_already_deducted' => false];
            if ($request->consumed_items && is_array($request->consumed_items)) {
                Log::info("Processing consumed items for production stage", [
                    'production_id' => $production->id,
                    'workflow_id' => $workflow->id,
                    'consumed_items_count' => count($request->consumed_items)
                ]);
                $stockDeductionInfo = $this->processConsumedItems($production, $workflow, $request->consumed_items);
                
                // Also update stage consumption tracking if we have stage consumption records
                $this->updateStageConsumptionTracking($production, $newStageId, $request->consumed_items);
            }

            // Create stock transactions and accounting entries based on stage flags
            Log::info("Creating stock transactions for production stage", [
                'production_id' => $production->id,
                'workflow_id' => $workflow->id,
                'stage_id' => $newStageId,
                'stage_name' => $stage?->name ?? 'Unknown'
            ]);
            $transactionResults = $this->createStockTransactions($production, $workflow, $request);

            // Record activity
            $this->recordActivity(
                $production,
                "Production status updated to {$request->status}" . 
                ($request->operator_notes ? " - {$request->operator_notes}" : ""),
                EventTypeEnum::STATUS_UPDATED->value
            );

            // 📋 LOG: Production Stage Update Completed
            Log::info("=== PRODUCTION STAGE UPDATE COMPLETED ===", [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'workflow_id' => $workflow->id,
                'stage_id' => $newStageId,
                'stage_name' => $stage?->name ?? 'Unknown',
                'status' => $request->status,
                'progress' => $request->progress ?? 0,
                'batch_size' => $production->batch_size,
                'no_of_quantity' => $production->no_of_quantity,
                'stock_movements_count' => isset($transactionResults['stock_movements']) ? count($transactionResults['stock_movements']) : 0,
                'account_transactions_count' => isset($transactionResults['account_transactions']) ? count($transactionResults['account_transactions']) : 0,
                'updated_at' => now()->toISOString()
            ]);

            // Prepare filled_items data for filling stage
            $filledItems = [];
            $currentStage = $production->currentStage;
            
            // Logic to calculate and update remaining quantity if in filling stage
            if ($currentStage && $currentStage->is_filling_stage) {
                Log::info("=== PRODUCTION FILLING STAGE DETECTED ===", [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'stage_id' => $currentStage->id,
                    'stage_name' => $currentStage->name,
                    'is_filling_stage' => $currentStage->is_filling_stage,
                    'current_status' => $request->status,
                    'batch_size' => $production->no_of_quantity ?? $production->batch_size ?? 0
                ]);
                
                // Calculate total consumed (filled) quantity for this production in filling stages
                $totalFilledQuantity = ItemConsumed::where('production_id', $production->id)
                    ->whereHas('stage', function($q) {
                        $q->where('is_filling_stage', true);
                    })
                    ->sum('consumed_quantity');
                
                $batchSize = $production->no_of_quantity ?? $production->batch_size ?? 0;
                $remainingQuantity = max(0, $batchSize - $totalFilledQuantity);
                
                Log::info("FILLING STAGE - Quantity Calculation", [
                    'production_id' => $production->id,
                    'batch_size' => $batchSize,
                    'total_filled' => $totalFilledQuantity,
                    'remaining' => $remainingQuantity,
                    'new_remaining_quantity' => $remainingQuantity
                ]);
                
                $production->update(['remaining_quantity' => $remainingQuantity]);
                
                Log::info("Updated remaining quantity", [
                    'production_id' => $production->id,
                    'batch_size' => $batchSize,
                    'total_filled' => $totalFilledQuantity,
                    'remaining' => $remainingQuantity
                ]);
            }

            if ($currentStage && $currentStage->is_filling_stage && $request->consumed_items && is_array($request->consumed_items)) {
                Log::info("FILLING STAGE - Processing Consumed Items", [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'consumed_items_count' => count($request->consumed_items),
                    'consumed_items' => $request->consumed_items
                ]);
                
                foreach ($request->consumed_items as $index => $item) {
                    if (isset($item['consumed_quantity']) && $item['consumed_quantity'] > 0) {
                        $material = RawProduct::find($item['material_id']);
                        
                        Log::info("FILLING STAGE - Processing Item", [
                            'production_id' => $production->id,
                            'item_index' => $index,
                            'material_id' => $item['material_id'],
                            'material_name' => $material ? $material->title : 'Unknown Material',
                            'consumed_quantity' => $item['consumed_quantity'],
                            'unit' => $item['unit'] ?? 'kg',
                            'is_formula_item' => $item['is_formula_item'] ?? false,
                            'notes' => $item['notes'] ?? null
                        ]);
                        
                        $filledItems[] = [
                            'material_id' => $item['material_id'],
                            'material_name' => $material ? $material->title : 'Unknown Material',
                            'material_code' => $material ? $material->item_code : null,
                            'quantity' => $item['consumed_quantity'],
                            'unit' => $item['unit'] ?? 'kg',
                            'notes' => $item['notes'] ?? null,
                            'is_formula_item' => $item['is_formula_item'] ?? false,
                        ];
                    }
                }
                
                Log::info("FILLING STAGE - Completed Processing Consumed Items", [
                    'production_id' => $production->id,
                    'total_filled_items' => count($filledItems)
                ]);
            }

            // Return array directly - doDBTransaction will wrap it in standard response format
            return [
                'production_id' => $production->id,
                'updated_status' => $request->status,
                'updated_at' => now()->toISOString(),
                'workflow_id' => $workflow->id,
                'current_stage' => $production->currentStage ? $production->currentStage->name : null,
                'progress' => $request->progress ?? 0,
                'stock_already_deducted' => $stockDeductionInfo['any_stock_already_deducted'] ?? false,
                'stock_info' => ($stockDeductionInfo['any_stock_already_deducted'] ?? false) ? 
                    'Some materials were already consumed during production initiation. No additional stock was deducted.' : 
                    null,
                'stock_movements_created' => $transactionResults['stock_movements'] ?? [],
                'account_transactions_created' => $transactionResults['account_transactions'] ?? [],
                'filled_items' => $filledItems, // NEW: Include filled items for filling stage
            ];
        }, 'Production status updated successfully', 'Failed to update production status');
    }

    /**
     * Validate material consumption
     */
    private function validateMaterialConsumption($materialData, $quantity, $production)
    {
        try {
            // Parse material data format: "ID|Name|Quantity|Unit"
            $materialParts = explode('|', $materialData);
            
            if (count($materialParts) < 2) {
                // Fallback: try to find by title if not in expected format
                $material = RawProduct::where('title', $materialData)->first();
                $materialName = $materialData;
            } else {
                // Use the ID from the parsed format
                $materialId = $materialParts[0];
                $materialName = $materialParts[1];
                $material = RawProduct::find($materialId);
            }
            
            if (!$material) {
                return [
                    'valid' => false,
                    'error' => "Material '{$materialName}' not found in system"
                ];
            }

            // Check if material is part of the production's formulation
            $isInFormulation = VersionIngredient::where('raw_product_id', $material->id)
                ->where('version_id', $production->version_id)
                ->where('is_active', 1)
                ->exists();

            if (!$isInFormulation) {
                return [
                    'valid' => false,
                    'error' => "Material '{$materialName}' is not part of this production's formulation"
                ];
            }

            // Check available stock
            $availableStock = ProductStock::where('raw_product_id', $material->id)
                ->where('company_id', auth()->user()->company_id)
                ->where('branch_id', auth()->user()->branch_id)
                ->sum('quantity');

            if ($availableStock < $quantity) {
                return [
                    'valid' => false,
                    'error' => "Insufficient stock for '{$materialName}'. Available: {$availableStock}, Required: {$quantity}"
                ];
            }

            return ['valid' => true];
            
        } catch (\Exception $e) {
            return [
                'valid' => false,
                'error' => 'Error validating material consumption: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Update production status with STRICT stage validation (STEP 8)
     * 
     * This method uses UpdateProductionStatusRequest for comprehensive validation:
     * - Cannot skip stages (must complete in order)
     * - Previous stage must be completed before moving to next
     * - Cannot mark as "Completed" if not on last stage
     * - Validates stage-specific requirements (e.g., reserves for Produced Goods stage)
     * 
     * @param UpdateProductionStatusRequest $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProductionStatusValidated(UpdateProductionStatusRequest $request, $id)
    {
        // The UpdateProductionStatusRequest handles all validation including:
        // - Stage order validation
        // - Previous stage completion check
        // - Final status restriction to last stage only
        // - Reserve validation for Produced Goods stage

        return $this->doDBTransaction(function () use ($request, $id) {
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }

            // Load production with relationships
            $production->load(['currentStage', 'pipeline', 'workflows', 'reserves']);
            
            Log::info("=== VALIDATED PRODUCTION STATUS UPDATE ===", [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'current_stage' => $production->currentStage?->name,
                'requested_status' => $request->status,
                'requested_stage_id' => $request->stage_id,
                'validation_passed' => true,
            ]);

            // Determine new stage ID
            $newStageId = $production->current_stage_id;
            $stage = null;
            
            if ($request->stage_id) {
                $stage = PipelineStage::where('id', $request->stage_id)
                    ->where('pipeline_id', $production->pipeline_id)
                    ->first();
                
                if ($stage) {
                    $newStageId = $stage->id;
                }
            } elseif ($request->current_stage) {
                $stage = PipelineStage::where('name', $request->current_stage)
                    ->where('pipeline_id', $production->pipeline_id)
                    ->first();
                
                if ($stage) {
                    $newStageId = $stage->id;
                }
            } else {
                $stage = $production->currentStage;
            }

            // Update production
            $production->update([
                'status' => $this->denormalizeStatus($request->status),
                'current_stage_id' => $newStageId,
            ]);

            $production->load('currentStage');

            // Create or update workflow
            $workflow = Workflow::updateOrCreate(
                [
                    'source_id' => $production->id,
                    'source_type' => Production::class,
                    'pipeline_stage_id' => $newStageId,
                ],
                [
                    'status' => $request->status,
                    'assigned_to_id' => $request->assigned_to,
                    'completed_by_id' => $request->completed_by,
                    'percentage_progress' => $request->progress ?? 0,
                    'is_quality_checked_completed' => $request->quality_check ?? false,
                    'operator_note' => $request->operator_notes,
                ]
            );

            // Process consumed items
            $stockDeductionInfo = ['any_stock_already_deducted' => false];
            if ($request->consumed_items && is_array($request->consumed_items)) {
                $stockDeductionInfo = $this->processConsumedItems($production, $workflow, $request->consumed_items);
                $this->updateStageConsumptionTracking($production, $newStageId, $request->consumed_items);
            }

            // Process additional materials (Step 7.4)
            if ($request->additional_materials && is_array($request->additional_materials)) {
                $this->processAdditionalMaterials($production, $workflow, $request->additional_materials);
            }

            // Create stock transactions based on stage flags
            $transactionResults = $this->createStockTransactions($production, $workflow, $request);

            // Record activity
            $this->recordActivity(
                $production,
                "Production status updated to {$request->status} (validated)" . 
                ($request->operator_notes ? " - {$request->operator_notes}" : ""),
                EventTypeEnum::STATUS_UPDATED->value
            );

            Log::info("=== VALIDATED PRODUCTION STATUS UPDATE COMPLETE ===", [
                'production_id' => $production->id,
                'workflow_id' => $workflow->id,
                'stage_name' => $stage?->name ?? 'Unknown',
                'status' => $request->status,
            ]);

            return [
                'production_id' => $production->id,
                'updated_status' => $request->status,
                'updated_at' => now()->toISOString(),
                'workflow_id' => $workflow->id,
                'current_stage' => $production->currentStage?->name,
                'progress' => $request->progress ?? 0,
                'validation_mode' => 'strict',
                'stock_movements_created' => $transactionResults['stock_movements'] ?? [],
                'account_transactions_created' => $transactionResults['account_transactions'] ?? [],
            ];
        }, 'Production status updated successfully (validated)', 'Failed to update production status');
    }

    /**
     * Process additional materials from modal input (Step 7.4)
     * 
     * For each additional material:
     * - Deduct from raw_products stock
     * - Create reserve entry (already consumed)
     * - Create accounting transaction
     */
    private function processAdditionalMaterials($production, $workflow, $additionalMaterials)
    {
        $currentStage = $production->currentStage;
        $totalAdditionalCost = 0;

        foreach ($additionalMaterials as $material) {
            $rawProductId = $material['raw_product_id'];
            $quantity = (float) $material['quantity'];
            $unit = $material['unit'] ?? 'KG';
            $notes = $material['notes'] ?? null;

            $rawProduct = RawProduct::find($rawProductId);
            if (!$rawProduct) {
                Log::warning("Additional material not found", ['raw_product_id' => $rawProductId]);
                continue;
            }

            // Calculate cost
            $unitPrice = getValuatedUnitPrice($rawProductId, 'opening_price') ?? 0;
            $lineCost = $quantity * $unitPrice;
            $totalAdditionalCost += $lineCost;

            // Create reserve entry (already consumed)
            ProductionReserve::create([
                'production_id' => $production->id,
                'formula_id' => $production->formula_id,
                'formula_version_id' => $production->version_id,
                'pipeline_stage_id' => $currentStage->id,
                'raw_product_id' => $rawProductId,
                'reserved_quantity' => $quantity,
                'reserved_unit' => $unit,
                'consumed_quantity' => $quantity, // Already consumed
                'status' => ProductionReserve::STATUS_FULLY_CONSUMED,
                'reserved_at' => now(),
                'consumed_at' => now(),
            ]);

            // Deduct from stock (FIFO)
            $remainingToDeduct = $quantity;
            $stockRecords = ProductStock::query()
                ->where('raw_product_id', $rawProductId)
                ->where('stock_type', 'raw_product')
                ->where('quantity', '>', 0)
                ->orderBy('created_at', 'asc')
                ->get();

            foreach ($stockRecords as $stockRecord) {
                if ($remainingToDeduct <= 0) break;

                $deductAmount = min($stockRecord->quantity, $remainingToDeduct);
                $stockRecord->quantity -= $deductAmount;
                $stockRecord->save();
                $remainingToDeduct -= $deductAmount;
            }

            Log::info("Additional material processed", [
                'production_id' => $production->id,
                'raw_product_id' => $rawProductId,
                'material_name' => $rawProduct->title,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_cost' => $lineCost,
            ]);
        }

        // Create accounting transaction for additional materials (Step 7.5 - Debit)
        if ($totalAdditionalCost > 0) {
            $inventoryItemsAccount = $this->getAccountByConfig('raw_material_stock_accounting_id', 'inventory');
            
            if ($inventoryItemsAccount) {
                $this->createAccountTransaction([
                    'account_id' => $inventoryItemsAccount->id,
                    'transaction_type' => 'debit',
                    'amount' => $totalAdditionalCost,
                    'source_type' => Production::class,
                    'source_id' => $production->id,
                    'description' => "Additional materials for Production #{$production->batch_number}",
                    'transaction_date' => now(),
                ]);

                Log::info("Accounting transaction created for additional materials", [
                    'production_id' => $production->id,
                    'account_id' => $inventoryItemsAccount->id,
                    'amount' => $totalAdditionalCost,
                    'type' => 'debit',
                ]);
            }
        }

        return $totalAdditionalCost;
    }

    /**
     * Log material consumption in workflow
     */
    private function logMaterialConsumption($workflow, $materialData, $quantity)
    {
        try {
            // Parse material data format: "ID|Name|Quantity|Unit"
            $materialParts = explode('|', $materialData);
            
            if (count($materialParts) < 2) {
                // Fallback: try to find by title if not in expected format
                $material = RawProduct::where('title', $materialData)->first();
            } else {
                // Use the ID from the parsed format
                $materialId = $materialParts[0];
                $material = RawProduct::find($materialId);
            }
            
            if ($material) {
                WorkflowItemConsumption::create([
                    'workflow_id' => $workflow->id,
                    'raw_product_id' => $material->id,
                    'quantity_consumed' => $quantity,
                    'consumed_by_id' => auth()->id(),
                    'consumed_at' => now(),
                ]);
            }
        } catch (\Exception $e) {
            // Log error but don't fail the entire operation
            Log::error('Failed to log material consumption: ' . $e->getMessage());
        }
    }

    /**
     * Get materials for a production with consumption details
     */
    public function getProductionMaterials($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            // Find production manually to handle cases where route model binding fails
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }

            // Load production with relationships
            $production->load(['formulation', 'formulationVersion', 'workflows']);
            
            // Get materials from formulation version
            $materials = [];
            
            if ($production->version_id) {
                // Get ingredients from formulation version
                $ingredients = VersionIngredient::with(['rawProduct.unit'])
                    ->where('version_id', $production->version_id)
                    ->where('is_active', 1)
                    ->get();
                
                foreach ($ingredients as $ingredient) {
                    $rawProduct = $ingredient->rawProduct;
                    if (!$rawProduct) continue;
                    
                    // Calculate required quantity based on batch size
                    $batchRatio = $production->no_of_quantity / ($production->formulationVersion->batch_size ?? 1);
                    $requiredQuantity = $ingredient->quantity * $batchRatio;
                    
                    // Get consumed quantity from workflow item consumptions
                    $consumedQuantity = $this->getConsumedQuantity($production->id, $rawProduct->id);
                    
                    // Get available stock for raw materials
                    $currentStock = ProductStock::where('raw_product_id', $rawProduct->id)
                        ->where('company_id', auth()->user()->company_id ?? null)
                        ->where('branch_id', auth()->user()->branch_id ?? null)
                        ->sum('quantity');
                    
                    $materials[] = [
                        'id' => $rawProduct->id,
                        'raw_product_id' => $rawProduct->id,
                        'name' => $rawProduct->title,
                        'code' => $rawProduct->item_code ?? null,
                        'unit' => $rawProduct->unit ? $rawProduct->unit->short_name : 'KG',
                        'required_quantity' => round($requiredQuantity, 2),
                        'consumed_quantity' => round($consumedQuantity, 2),
                        'batch_ratio' => round($batchRatio, 2),
                        'is_formula_item' => true,
                        'cost_per_unit' => $rawProduct->cost ?? 0,
                        'total_cost' => round(($rawProduct->cost ?? 0) * $requiredQuantity, 2),
                        'category' => $rawProduct->rawProductCategory ? $rawProduct->rawProductCategory->name : 'Uncategorized',
                        'available_stock' => round($currentStock, 2),
                    ];
                }
            } elseif ($production->formula_id) {
                // Fallback to formulation items if no version
                $formulationItems = $production->formulation->formulationItems()
                    ->with(['rawProduct.unit'])
                    ->where('is_active', 1)
                    ->get();
                
                foreach ($formulationItems as $item) {
                    $rawProduct = $item->rawProduct;
                    if (!$rawProduct) continue;
                    
                    // Calculate required quantity based on batch size
                    $batchRatio = $production->no_of_quantity / 1; // Default batch size of 1
                    $requiredQuantity = $item->quantity * $batchRatio;
                    
                    // Get consumed quantity from workflow item consumptions
                    $consumedQuantity = $this->getConsumedQuantity($production->id, $rawProduct->id);
                    
                    $materials[] = [
                        'id' => $rawProduct->id,
                        'name' => $rawProduct->title,
                        'unit' => $rawProduct->unit ? $rawProduct->unit->short_name : 'KG',
                        'required_quantity' => round($requiredQuantity, 2),
                        'consumed_quantity' => round($consumedQuantity, 2),
                        'batch_ratio' => round($batchRatio, 2),
                        'is_formula_item' => true,
                        'cost_per_unit' => $rawProduct->cost ?? 0,
                        'total_cost' => round(($rawProduct->cost ?? 0) * $requiredQuantity, 2),
                    ];
                }
            }
            
            // Get consumed items history
            $consumedItems = ItemConsumed::with(['material', 'stage', 'consumedBy'])
                ->where('production_id', $production->id)
                ->orderBy('consumed_at', 'desc')
                ->get()
                ->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'material_id' => $item->material_id,
                        'material_name' => $item->material ? ($item->material->title ?? $item->material->formula_name ?? 'Unknown') : 'Unknown',
                        'consumed_quantity' => $item->consumed_quantity,
                        'unit' => $item->unit,
                        'stage_name' => $item->stage ? $item->stage->name : 'Unknown',
                        'consumed_at' => $item->consumed_at,
                        'consumed_by' => $item->consumedBy ? $item->consumedBy->name : 'Unknown',
                        'is_formula_item' => $item->is_formula_item,
                        'notes' => $item->notes,
                    ];
                });

            // Add extra materials from consumed items that are not formula items
            $extraConsumedItems = ItemConsumed::with(['material.unit'])
                ->where('production_id', $production->id)
                ->where('is_formula_item', false)
                ->get();

            foreach ($extraConsumedItems as $extraItem) {
                if ($extraItem->material) {
                    // Check if this material is already in the materials array
                    $existingMaterial = collect($materials)->firstWhere('id', $extraItem->material->id);
                    
                    if (!$existingMaterial) {
                        $materials[] = [
                            'id' => $extraItem->material->id,
                            'name' => $extraItem->material->title ?? $extraItem->material->formula_name ?? 'Unknown',
                            'unit' => $extraItem->material->unit->name ?? $extraItem->unit ?? 'kg',
                            'required_quantity' => 0, // Extra materials don't have required quantity
                            'consumed_quantity' => round($extraItem->consumed_quantity, 2),
                            'batch_ratio' => 0,
                            'is_formula_item' => false,
                            'cost_per_unit' => $extraItem->material->cost ?? 0,
                            'total_cost' => round(($extraItem->material->cost ?? 0) * $extraItem->consumed_quantity, 2),
                        ];
                    }
                }
            }

            // Separate formula materials - all formula materials are regular raw materials
            $formulaMaterials = array_filter($materials, fn($m) => $m['is_formula_item']);
            $extraMaterials = array_filter($materials, fn($m) => !$m['is_formula_item']);
            
            // Initialize produced goods materials array
            $producedGoodsMaterials = [];

            // IMPORTANT: Include the CURRENT formula's previous batches
            // This allows using previous batches of the same formula in new productions
            $currentFormulaId = $production->formula_id;
            
            Log::info("Getting production materials", [
                'production_id' => $production->id,
                'current_formula_id' => $currentFormulaId,
                'batch_number' => $production->batch_number
            ]);

            // Get formulas that can be used as raw products (formula-level flag)
            // PLUS the current formula (to include its previous batches)
            $formulasAsRawProducts = Formulation::where(function($query) use ($currentFormulaId) {
                    $query->where('consider_as_raw_product', true)
                          ->orWhere('id', $currentFormulaId);
                })
                ->where('status', 'active')
                ->with(['category', 'currentVersion'])
                ->orderBy('created_at', 'DESC')
                ->get();

            foreach ($formulasAsRawProducts as $formula) {
                $availableBatches = [];
                
                // APPROACH 1: Get batches from product_stocks table (completed productions with stock)
                $stockBatches = ProductStock::withoutGlobalScopes()
                    ->whereIn('stock_type', ['finish_goods', 'produced_good'])
                    ->where('quantity', '>', 0)
                    ->whereHas('production', function($q) use ($formula, $production) {
                        $q->withoutGlobalScopes()
                          ->where('formula_id', $formula->id)
                          ->where('id', '!=', $production->id);
                    })
                    ->with(['production' => function($q) {
                        $q->withoutGlobalScopes();
                    }])
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->groupBy('batch_number')
                    ->map(function ($stockRecords) use ($formula) {
                        $firstRecord = $stockRecords->first();
                        $batchProduction = $firstRecord->production;
                        $totalQuantity = $stockRecords->sum('quantity');
                        
                        if (!$batchProduction) {
                            return null;
                        }
                        
                        Log::info("Found batch with stock from product_stocks", [
                            'production_id' => $batchProduction->id,
                            'batch_number' => $firstRecord->batch_number,
                            'total_quantity' => $totalQuantity,
                            'stock_records_count' => $stockRecords->count(),
                            'formula_id' => $formula->id
                        ]);
                        
                        // Calculate unit cost from consumed items
                        $totalCost = 0;
                        $consumedItems = ItemConsumed::where('production_id', $batchProduction->id)->get();
                        foreach ($consumedItems as $item) {
                            $rawProduct = RawProduct::find($item->material_id);
                            if ($rawProduct) {
                                $unitPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                                $totalCost += $unitPrice * $item->consumed_quantity;
                            }
                        }
                        
                        $batchQuantity = $batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 1;
                        $unitCost = $batchQuantity > 0 ? round($totalCost / $batchQuantity, 4) : 0;
                        
                        return [
                            'production_id' => $batchProduction->id,
                            'batch_number' => $firstRecord->batch_number,
                            'batch_id' => $batchProduction->id,
                            'available_stock' => floatval($totalQuantity),
                            'total_produced' => floatval($batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 0),
                            'produced_date' => $batchProduction->created_at->toIso8601String(),
                            'formula_id' => $formula->id,
                            'batch_total_cost' => round($totalCost, 2),
                            'unit_cost' => $unitCost,
                            'unit_price' => round($unitCost, 2),
                            'source' => 'product_stocks',
                        ];
                    })
                    ->filter()
                    ->values()
                    ->toArray();
                
                $availableBatches = array_merge($availableBatches, $stockBatches);
                
                // APPROACH 2: Get in-progress/completed productions that have no_of_quantity set
                // This shows productions that are being processed and will have stock soon
                $existingBatchNumbers = array_column($availableBatches, 'batch_number');
                
                $productionBatches = Production::withoutGlobalScopes()
                    ->where('formula_id', $formula->id)
                    ->where('id', '!=', $production->id)
                    ->whereNotIn('status', [StatusEnum::Cancelled->value, StatusEnum::Draft->value])
                    ->where('no_of_quantity', '>', 0)
                    ->whereNotIn('batch_number', $existingBatchNumbers) // Avoid duplicates
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->map(function ($batchProduction) use ($formula) {
                        // Check if there's any stock in product_stocks for this production
                        $stockQuantity = ProductStock::withoutGlobalScopes()
                            ->where('production_id', $batchProduction->id)
                            ->whereIn('stock_type', ['finish_goods', 'produced_good'])
                            ->sum('quantity');
                        
                        // Use stock quantity if available, otherwise use no_of_quantity as potential stock
                        $availableStock = $stockQuantity > 0 ? $stockQuantity : floatval($batchProduction->no_of_quantity);
                        
                        Log::info("Found production batch", [
                            'production_id' => $batchProduction->id,
                            'batch_number' => $batchProduction->batch_number,
                            'status' => $batchProduction->status,
                            'no_of_quantity' => $batchProduction->no_of_quantity,
                            'stock_quantity' => $stockQuantity,
                            'available_stock' => $availableStock,
                            'formula_id' => $formula->id
                        ]);
                        
                        // Calculate unit cost from consumed items
                        $totalCost = 0;
                        $consumedItems = ItemConsumed::where('production_id', $batchProduction->id)->get();
                        foreach ($consumedItems as $item) {
                            $rawProduct = RawProduct::find($item->material_id);
                            if ($rawProduct) {
                                $unitPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                                $totalCost += $unitPrice * $item->consumed_quantity;
                            }
                        }
                        
                        $batchQuantity = $batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 1;
                        $unitCost = $batchQuantity > 0 ? round($totalCost / $batchQuantity, 4) : 0;
                        
                        return [
                            'production_id' => $batchProduction->id,
                            'batch_number' => $batchProduction->batch_number,
                            'batch_id' => $batchProduction->id,
                            'available_stock' => $availableStock,
                            'total_produced' => floatval($batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 0),
                            'produced_date' => $batchProduction->created_at->toIso8601String(),
                            'formula_id' => $formula->id,
                            'batch_total_cost' => round($totalCost, 2),
                            'unit_cost' => $unitCost,
                            'unit_price' => round($unitCost, 2),
                            'status' => $batchProduction->status,
                            'source' => 'production',
                        ];
                    })
                    ->filter(fn($batch) => $batch['available_stock'] > 0)
                    ->values()
                    ->toArray();
                
                $availableBatches = array_merge($availableBatches, $productionBatches);

                Log::info("Available batches for formula", [
                    'formula_id' => $formula->id,
                    'formula_name' => $formula->formula_name,
                    'batches_count' => count($availableBatches),
                    'batches' => $availableBatches
                ]);

                // Calculate total available stock across all batches
                $totalAvailableStock = array_sum(array_column($availableBatches, 'available_stock'));
                
                // Add all formulas with consider_as_raw_product = true OR current formula
                // available_batches will be empty array if no batches exist yet
                $producedGoodsMaterials[] = [
                    'id' => $formula->id,
                    'raw_product_id' => null, // This is a formula, not a raw product
                    'name' => $formula->formula_name,
                    'code' => $formula->formula_code,
                    'unit' => 'KG', // Default unit
                    'category' => 'Finished Goods',
                    'formula_id' => $formula->id,
                    'formula_name' => $formula->formula_name,
                    'color_code' => $formula->color_code ?? null,
                    'consider_as_raw_product' => $formula->consider_as_raw_product ?? false,
                    'available_stock' => $totalAvailableStock, // Total stock across all batches
                    'available_batches' => $availableBatches,
                    'batches_count' => count($availableBatches),
                ];
            }

            Log::info("Final produced goods materials", [
                'production_id' => $production->id,
                'current_formula_id' => $currentFormulaId,
                'total_formulas' => count($producedGoodsMaterials),
                'produced_goods_materials' => $producedGoodsMaterials
            ]);

            // Get formula material IDs to identify which materials are part of the formula
            $formulaMaterialIds = [];
            if ($production->version_id) {
                $formulaMaterialIds = VersionIngredient::where('version_id', $production->version_id)
                    ->where('is_active', 1)
                    ->pluck('raw_product_id')
                    ->toArray();
            }

            // Get available raw materials INCLUDING formula materials with their current stock
            $availableRawMaterials = RawProduct::with(['unit:id,name,short_name', 'rawProductCategory:id,name'])
                ->where('is_active', true)
                ->select(['id', 'title', 'item_code', 'unit_id', 'raw_product_category_id'])
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($material) use ($formulaMaterialIds) {
                    $currentStock = ProductStock::where('raw_product_id', $material->id)
                        ->where('company_id', auth()->user()->company_id ?? null)
                        ->where('branch_id', auth()->user()->branch_id ?? null)
                        ->sum('quantity');
                    
                    return [
                        'id' => $material->id,
                        'name' => $material->title ?? $material->formula_name ?? 'Unknown',
                        'code' => $material->item_code ?? $material->formula_code ?? 'N/A',
                        'unit' => $material->unit ? $material->unit->short_name : 'Unit',
                        'category' => $material->rawProductCategory ? $material->rawProductCategory->name : 'Uncategorized',
                        'is_formula_item' => in_array($material->id, $formulaMaterialIds),
                        'current_stock' => round($currentStock, 2),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => [
                    'formula_materials' => array_values($formulaMaterials),
                    'produced_goods_materials' => array_values($producedGoodsMaterials),
                    'extra_materials' => array_values($extraMaterials),
                    'consumed_items' => $consumedItems,
                    'available_raw_materials' => $availableRawMaterials,
                ],
                'production_info' => [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'batch_size' => $production->no_of_quantity,
                    'formula_name' => $production->formulation ? $production->formulation->formula_name : 'Unknown',
                    'version' => $production->formulationVersion ? $production->formulationVersion->version_number : 'N/A',
                    'total_consumed_items' => $production->total_consumed_items ?? 0,
                    'consumption_completed_at' => $production->consumption_completed_at,
                ],
            ]);
        }, 'Production materials retrieved successfully', 'Failed to retrieve production materials');
    }

    /**
     * Get consumed items history for a production
     */
    public function getConsumedItems($id, Request $request)
    {
        $request->validate([
            'stage_id' => 'nullable|exists:pipeline_stages,id',
            'material_id' => 'nullable|exists:raw_products,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        return $this->doDBTransaction(function () use ($id, $request) {
            // Find production manually to handle cases where route model binding fails
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }

            // Build query for consumed items
            $query = ItemConsumed::with(['material', 'stage', 'consumedBy'])
                ->where('production_id', $production->id);

            // Apply filters
            if ($request->stage_id) {
                $query->where('stage_id', $request->stage_id);
            }

            if ($request->material_id) {
                $query->where('material_id', $request->material_id);
            }

            if ($request->date_from) {
                $query->whereDate('consumed_at', '>=', $request->date_from);
            }

            if ($request->date_to) {
                $query->whereDate('consumed_at', '<=', $request->date_to);
            }

            $consumedItems = $query->orderBy('consumed_at', 'desc')->get();

            // Format consumed items
            $formattedItems = $consumedItems->map(function ($item) {
                return [
                    'id' => $item->id,
                    'material_id' => $item->material_id,
                    'material_name' => $item->material ? ($item->material->title ?? $item->material->formula_name ?? 'Unknown') : 'Unknown',
                    'consumed_quantity' => $item->consumed_quantity,
                    'unit' => $item->unit,
                    'stage_name' => $item->stage ? $item->stage->name : 'Unknown',
                    'consumed_at' => $item->consumed_at,
                    'consumed_by' => $item->consumedBy ? $item->consumedBy->name : 'Unknown',
                    'is_formula_item' => $item->is_formula_item,
                    'notes' => $item->notes,
                ];
            });

            // Calculate summary
            $totalItems = $consumedItems->count();
            $totalQuantity = $consumedItems->sum('consumed_quantity');
            $formulaItems = $consumedItems->where('is_formula_item', true);
            $extraItems = $consumedItems->where('is_formula_item', false);

            $summary = [
                'total_items' => $totalItems,
                'total_quantity' => round($totalQuantity, 4),
                'formula_items' => [
                    'count' => $formulaItems->count(),
                    'total_quantity' => round($formulaItems->sum('consumed_quantity'), 4),
                ],
                'extra_items' => [
                    'count' => $extraItems->count(),
                    'total_quantity' => round($extraItems->sum('consumed_quantity'), 4),
                ],
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'consumed_items' => $formattedItems,
                    'summary' => $summary,
                ],
                'production_info' => [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'total_consumed_items' => $production->total_consumed_items ?? 0,
                    'consumption_completed_at' => $production->consumption_completed_at,
                ],
                'filters_applied' => [
                    'stage_id' => $request->stage_id,
                    'material_id' => $request->material_id,
                    'date_from' => $request->date_from,
                    'date_to' => $request->date_to,
                ],
            ]);
        }, 'Consumed items retrieved successfully', 'Failed to retrieve consumed items');
    }

    /**
     * Get stock quantity for a specific material
     */
    public function getMaterialStockQuantity($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            // Find the material
            $material = RawProduct::find($id);
            
            if (!$material) {
                return [
                    'success' => false,
                    'message' => 'Material not found',
                    'error' => "Material with ID {$id} does not exist",
                ];
            }

            // Get stock quantities
            $stockQuery = ProductStock::where('raw_product_id', $id)
                ->where('company_id', auth()->user()->company_id)
                ->where('branch_id', auth()->user()->branch_id);

            $totalQuantity = $stockQuery->sum('quantity');
            
            // Calculate reserved quantity (materials allocated to active productions)
            $reservedQuantity = $this->getReservedQuantity($id);
            
            // Fix: Don't reserve more than what's available to prevent negative available quantity
            $actualReservedQuantity = min($reservedQuantity, $totalQuantity);
            $availableQuantity = $totalQuantity - $actualReservedQuantity;
            
            return [
                'success' => true,
                'data' => [
                    'material_id' => $material->id,
                    'material_name' => $material->title ?? $material->formula_name ?? 'Unknown',
                    'unit' => $material->unit->name ?? 'kg',
                    'available_quantity' => round($availableQuantity, 2),
                    'reserved_quantity' => round($actualReservedQuantity, 2),
                    'total_quantity' => round($totalQuantity, 2),
                    'cost_per_unit' => $material->cost ?? 0,
                    'total_value' => round(($material->cost ?? 0) * $totalQuantity, 2),
                ],
            ];
        }, 'Material stock quantity retrieved successfully', 'Failed to retrieve material stock quantity');
    }

    /**
     * Get reserved quantity for a material (allocated to active productions)
     */
    private function getReservedQuantity($materialId)
    {
        // Get all active productions that use this material
        $activeProductions = Production::where(function ($query) use ($materialId) {
            $query->whereHas('formulationVersion.ingredients', function ($q) use ($materialId) {
                $q->where('raw_product_id', $materialId)->where('is_active', 1);
            })
            ->orWhereHas('formulation.formulationItems', function ($q) use ($materialId) {
                $q->where('raw_product_id', $materialId)->where('is_active', 1);
            });
        })
        ->where('status', '!=', 'Completed')
        ->where('status', '!=', 'Cancelled')
        ->get();

        $reservedQuantity = 0;
        
        foreach ($activeProductions as $production) {
            // Calculate required quantity for this production
            $requiredQuantity = $this->getRequiredQuantityForProduction($production, $materialId);
            $consumedQuantity = $this->getConsumedQuantity($production->id, $materialId);
            
            // Reserved quantity is required minus consumed
            $reservedQuantity += max(0, $requiredQuantity - $consumedQuantity);
        }
        
        return $reservedQuantity;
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
                // Use production's batch_size if available, otherwise use no_of_quantity
                $batchSize = $production->batch_size ?? $production->no_of_quantity;
                $batchRatio = $production->no_of_quantity / ($batchSize > 0 ? $batchSize : 1);
                return $ingredient->quantity * $batchRatio;
            }
        } elseif ($production->formula_id) {
            $formulationItem = $production->formulation->formulationItems()
                ->where('raw_product_id', $materialId)
                ->where('is_active', 1)
                ->first();
            
            if ($formulationItem) {
                // Use production's batch_size if available, otherwise default to no_of_quantity
                $batchSize = $production->batch_size ?? $production->no_of_quantity;
                $batchRatio = $production->no_of_quantity / ($batchSize > 0 ? $batchSize : 1);
                return $formulationItem->quantity * $batchRatio;
            }
        }
        
        return 0;
    }

    /**
     * Get consumed quantity for a material in a production
     */

    private function getConsumedQuantity($productionId, $rawProductId)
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
            ->where('raw_product_id', $rawProductId)
            ->sum('quantity_consumed') ?? 0;
    }

    /**
     * Validate status transitions (no backward movement)
     */
    private function canTransitionToStatus($currentStatus, $newStatus)
    {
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

        // Allow specific backward movements (e.g., from quality_check back to in_progress)
        $allowedBackwardTransitions = [
            'quality_check' => ['in_progress'],
            'completed' => ['quality_check'], // Allow reopening for quality issues
        ];

        return in_array($newStatus, $allowedBackwardTransitions[$currentStatus] ?? []);
    }

    /**
     * Material Selection API Methods
     */

    /**
     * Get materials from selected formula with remaining quantities
     */
    public function getMaterialsFromFormula(Request $request)
{
    try {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version_id' => 'nullable|exists:formulation_versions,id',
            'batch_size' => 'required|numeric|min:0.000001',
            'production_quantity' => 'required|numeric|min:0.000001'
        ]);

        $formula = Formulation::with(['formulationItems.rawProduct.unit', 'formulationItems.unit'])
            ->findOrFail($request->formula_id);

        // Get version ingredients if version_id is provided
        $ingredients = $request->version_id 
            ? VersionIngredient::with(['rawProduct.unit', 'unit'])
                ->where('version_id', $request->version_id)
                ->where('is_active', 1)
                ->get()
            : $formula->formulationItems()->with(['rawProduct.unit', 'unit'])
                ->where('is_active', 1)
                ->get();

        $materials = [];
        $batchSizeRatio = $request->production_quantity / $request->batch_size;

        foreach ($ingredients as $ingredient) {
            $rawProduct = $ingredient->rawProduct;
            if (!$rawProduct) continue;

            // Calculate required quantity based on batch size ratio
            $requiredQuantity = $ingredient->quantity * $batchSizeRatio;
            
            // Get current stock quantity
            $stockQuantity = $this->getStockQuantity($rawProduct->id);
            
            // Calculate remaining quantity after this production
            $remainingQuantity = $stockQuantity - $requiredQuantity;
            
            // Determine if it's a formula item or non-formula item
            $itemType = $this->isFormulaItem($rawProduct->id) ? 'Formula Item' : 'Non Formula Item';
            
            // Format material name
            $materialName = $this->formatMaterialName(
                $rawProduct->name, 
                $remainingQuantity, 
                $itemType,
                $rawProduct->unit->name ?? 'Unit'
            );

            $materials[] = [
                'id' => $rawProduct->id,
                'name' => $rawProduct->name,
                'formatted_name' => $materialName,
                'required_quantity' => round($requiredQuantity, 4),
                'current_stock' => round($stockQuantity, 4),
                'remaining_quantity' => round($remainingQuantity, 4),
                'unit' => $rawProduct->unit->name ?? 'Unit',
                'item_type' => $itemType,
                'is_sufficient' => $stockQuantity >= $requiredQuantity,
                'shortage' => $stockQuantity < $requiredQuantity ? round($requiredQuantity - $stockQuantity, 4) : 0,
                'ingredient_id' => $ingredient->id,
                'cost_per_unit' => $rawProduct->cost ?? 0,
                'total_cost' => round(($rawProduct->cost ?? 0) * $requiredQuantity, 2)
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'materials' => $materials,
                'batch_size_ratio' => round($batchSizeRatio, 4),
                'total_materials' => count($materials),
                'sufficient_materials' => count(array_filter($materials, fn($m) => $m['is_sufficient'])),
                'insufficient_materials' => count(array_filter($materials, fn($m) => !$m['is_sufficient'])),
                'total_estimated_cost' => round(array_sum(array_column($materials, 'total_cost')), 2)
            ]
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to get materials from formula',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Check stock quantities for non-formula items
 */
public function checkStockQuantities(Request $request)
{
    try {
        $request->validate([
            'materials' => 'required|array',
            'materials.*.raw_product_id' => 'required|exists:raw_products,id',
            'materials.*.required_quantity' => 'required|numeric|min:0'
        ]);

        $stockChecks = [];
        
        foreach ($request->materials as $material) {
            $rawProduct = RawProduct::with('unit')->find($material['raw_product_id']);
            if (!$rawProduct) continue;

            $stockQuantity = $this->getStockQuantity($rawProduct->id);
            $requiredQuantity = $material['required_quantity'];
            $isNonFormulaItem = !$this->isFormulaItem($rawProduct->id);

            $stockChecks[] = [
                'raw_product_id' => $rawProduct->id,
                'name' => $rawProduct->name,
                'current_stock' => round($stockQuantity, 4),
                'required_quantity' => round($requiredQuantity, 4),
                'is_sufficient' => $stockQuantity >= $requiredQuantity,
                'shortage' => $stockQuantity < $requiredQuantity ? round($requiredQuantity - $stockQuantity, 4) : 0,
                'is_non_formula_item' => $isNonFormulaItem,
                'unit' => $rawProduct->unit->name ?? 'Unit',
                'requires_attention' => $isNonFormulaItem && $stockQuantity < $requiredQuantity
            ];
        }

        $criticalShortages = array_filter($stockChecks, fn($check) => $check['requires_attention']);

        return response()->json([
            'success' => true,
            'data' => [
                'stock_checks' => $stockChecks,
                'total_items' => count($stockChecks),
                'sufficient_items' => count(array_filter($stockChecks, fn($check) => $check['is_sufficient'])),
                'critical_shortages' => count($criticalShortages),
                'critical_items' => array_values($criticalShortages)
            ]
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to check stock quantities',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Validate consumption quantities against available stock
 */
public function validateConsumptionQuantities(Request $request)
{
    try {
        $request->validate([
            'production_id' => 'required|exists:productions,id',
            'consumption_items' => 'required|array',
            'consumption_items.*.raw_product_id' => 'required|exists:raw_products,id',
            'consumption_items.*.quantity_to_consume' => 'required|numeric|min:0'
        ]);

        $production = Production::findOrFail($request->production_id);
        $validationResults = [];
        $totalValidationErrors = 0;

        foreach ($request->consumption_items as $item) {
            $rawProduct = RawProduct::with('unit')->find($item['raw_product_id']);
            if (!$rawProduct) continue;

            $currentStock = $this->getStockQuantity($rawProduct->id);
            $quantityToConsume = $item['quantity_to_consume'];
            $isValid = $currentStock >= $quantityToConsume;

            if (!$isValid) {
                $totalValidationErrors++;
            }

            $validationResults[] = [
                'raw_product_id' => $rawProduct->id,
                'name' => $rawProduct->name,
                'current_stock' => round($currentStock, 4),
                'quantity_to_consume' => round($quantityToConsume, 4),
                'is_valid' => $isValid,
                'shortage' => !$isValid ? round($quantityToConsume - $currentStock, 4) : 0,
                'unit' => $rawProduct->unit->name ?? 'Unit',
                'validation_message' => $isValid 
                    ? 'Sufficient stock available' 
                    : "Insufficient stock. Need {$quantityToConsume}, have {$currentStock}"
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'validation_results' => $validationResults,
                'is_valid_overall' => $totalValidationErrors === 0,
                'total_items' => count($validationResults),
                'valid_items' => count($validationResults) - $totalValidationErrors,
                'invalid_items' => $totalValidationErrors,
                'can_proceed' => $totalValidationErrors === 0
            ]
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to validate consumption quantities',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Calculate batch size ratios for production scaling
 */
public function calculateBatchSizeRatios(Request $request)
{
    try {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version_id' => 'nullable|exists:formulation_versions,id',
            'original_batch_size' => 'required|numeric|min:0.000001',
            'target_quantities' => 'required|array',
            'target_quantities.*' => 'numeric|min:0.000001'
        ]);

        $formula = Formulation::findOrFail($request->formula_id);
        $originalBatchSize = $request->original_batch_size;
        $calculations = [];

        foreach ($request->target_quantities as $index => $targetQuantity) {
            $ratio = $targetQuantity / $originalBatchSize;
            
            $calculations[] = [
                'scenario' => $index + 1,
                'target_quantity' => round($targetQuantity, 4),
                'original_batch_size' => round($originalBatchSize, 4),
                'ratio' => round($ratio, 6),
                'scaling_factor' => round($ratio, 2),
                'per_kg_basis' => round($ratio * 1000, 2), // Convert to per kg if needed
                'efficiency_rating' => $this->calculateEfficiencyRating($ratio)
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'formula_id' => $request->formula_id,
                'formula_name' => $formula->name ?? 'Unknown Formula',
                'calculations' => $calculations,
                'recommended_scenario' => $this->getRecommendedScenario($calculations)
            ]
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Failed to calculate batch size ratios',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Private helper methods for Material Selection API
 */

/**
 * Get current stock quantity for a raw product
 */
private function getStockQuantity($rawProductId)
{
    // Get stock from ProductStock table
    $stock = ProductStock::where('raw_product_id', $rawProductId)
        ->where('company_id', auth()->user()->company_id)
        ->where('branch_id', auth()->user()->branch_id)
        ->sum('quantity');

    return $stock ?? 0;
}

/**
 * Check if a raw product is used in any formula (formula item)
 */
private function isFormulaItem($rawProductId)
{
    return VersionIngredient::where('raw_product_id', $rawProductId)
        ->where('is_active', 1)
        ->exists();
}

/**
 * Format material name with remaining quantity and type
 */
private function formatMaterialName($name, $remainingQuantity, $itemType, $unit)
{
    $remainingText = $remainingQuantity >= 0 
        ? "({$remainingQuantity} {$unit} remaining)" 
        : "({$remainingQuantity} {$unit} shortage)";
        
    return "{$name} - {$remainingText} - {$itemType}";
}

/**
 * Calculate efficiency rating based on scaling ratio
 */
private function calculateEfficiencyRating($ratio)
{
    if ($ratio >= 0.8 && $ratio <= 1.2) {
        return 'Optimal';
    } elseif ($ratio >= 0.5 && $ratio <= 2.0) {
        return 'Good';
    } elseif ($ratio >= 0.2 && $ratio <= 5.0) {
        return 'Acceptable';
    } else {
        return 'Poor';
    }
}

/**
 * Get recommended scenario from calculations
 */
private function getRecommendedScenario($calculations)
{
    $optimalScenarios = array_filter($calculations, fn($calc) => $calc['efficiency_rating'] === 'Optimal');
    
    if (!empty($optimalScenarios)) {
        return reset($optimalScenarios);
    }

    $goodScenarios = array_filter($calculations, fn($calc) => $calc['efficiency_rating'] === 'Good');
    
    if (!empty($goodScenarios)) {
        return reset($goodScenarios);
    }

    return reset($calculations); // Return first scenario if none are optimal/good
 }

    /**
     * Get production pipelines where model = "Production"
     */
    public function getProductionPipelinesForModel()
    {
        return $this->doDBTransaction(function () {
            return Pipeline::where('model', 'Production')
                ->where('status', 'active')
                ->with(['stages' => function ($query) {
                    $query->orderBy('order');
                }])
                ->select('id', 'code', 'name', 'description', 'is_default')
                ->orderBy('is_default', 'desc')
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($pipeline) {
                    return [
                        'id' => $pipeline->id,
                        'code' => $pipeline->code,
                        'name' => $pipeline->name,
                        'description' => $pipeline->description,
                        'is_default' => $pipeline->is_default,
                        'display_name' => $pipeline->name . ' (' . $pipeline->code . ')',
                        'stages_count' => $pipeline->stages->count(),
                        'stages' => $pipeline->stages->map(function ($stage) {
                            return [
                                'id' => $stage->id,
                                'name' => $stage->name,
                                'order' => $stage->order,
                                'probability' => $stage->probability,
                                'description' => $stage->description,
                                'is_produced_good_stage' => $stage->is_produced_good_stage ?? false,
                                'is_filling_stage' => $stage->is_filling_stage ?? false,
                                'is_final_stage' => $stage->is_final_stage ?? false,
                            ];
                        }),
                    ];
                });
        }, 'Production pipelines retrieved successfully', 'Failed to retrieve production pipelines');
    }

    /**
     * Get stages for pipeline associated with a production
     */
    public function getPipelineStages($productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            // First get the production
            $production = Production::findOrFail($productionId);
            
            // Check if production has a pipeline
            if (!$production->pipeline_id) {
                throw new \Exception('Production does not have an associated pipeline');
            }
            
            // Get the pipeline
            $pipeline = Pipeline::find($production->pipeline_id);
            
            if (!$pipeline) {
                throw new \Exception("Pipeline not found for production. Pipeline ID: {$production->pipeline_id}");
            }
            
            $stages = $pipeline->stages()
                ->orderBy('order')
                ->get()
                ->map(function ($stage) {
                    return [
                        'id' => $stage->id,
                        'name' => $stage->name,
                        'description' => $stage->description,
                        'order' => $stage->order,
                        'probability' => $stage->probability,
                        'is_produced_good_stage' => $stage->is_produced_good_stage,
                        'is_filling_stage' => $stage->is_filling_stage,
                        'pipeline_id' => $stage->pipeline_id,
                        'max_days_in_stage' => $stage->max_days_in_stage,
                        'hours' => $stage->hours,
                        'minutes' => $stage->minutes,
                        'status' => $stage->status,
                        'created_at' => $stage->created_at,
                        'updated_at' => $stage->updated_at,
                    ];
                });

            return [
                'production' => [
                    'id' => $production->id,
                    'batch_number' => $production->batch_number,
                ],
                'pipeline' => [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'code' => $pipeline->code,
                ],
                'stages' => $stages,
            ];
        }, 'Pipeline stages retrieved successfully', 'Failed to retrieve pipeline stages');
    }

    /**
     * Get current stage of production
     */
    public function getCurrentStage($productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            // First get the production without eager loading to avoid pipeline constraint issues
            $production = Production::findOrFail($productionId);
            
            // Check if pipeline exists before trying to load it
            $pipeline = null;
            if ($production->pipeline_id) {
                $pipeline = Pipeline::with('stages')->find($production->pipeline_id);
            }
            
            // Load current stage separately
            $currentStage = $production->currentStage;

            if (!$currentStage) {
                throw new \Exception('Production current stage not found');
            }
            
            if (!$pipeline) {
                throw new \Exception("Pipeline not found for production. Pipeline ID: {$production->pipeline_id}");
            }

            // Get all stages for context
            $allStages = $pipeline->stages()->orderBy('order')->get();
            $currentStageIndex = $allStages->search(function ($stage) use ($currentStage) {
                return $stage->id === $currentStage->id;
            });

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'current_stage' => [
                    'id' => $currentStage->id,
                    'name' => $currentStage->name,
                    'description' => $currentStage->description,
                    'order' => $currentStage->order,
                    'probability' => $currentStage->probability,
                    'is_produced_good_stage' => $currentStage->is_produced_good_stage,
                    'is_final_stage' => $currentStage->is_final_stage,
                ],
                'pipeline' => [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'code' => $pipeline->code,
                    'total_stages' => $allStages->count(),
                    'current_position' => $currentStageIndex + 1,
                ],
                'progress' => [
                    'percentage' => round((($currentStageIndex + 1) / $allStages->count()) * 100, 2),
                    'stage_position' => $currentStageIndex + 1,
                    'total_stages' => $allStages->count(),
                ],
            ];
        }, 'Current stage retrieved successfully', 'Failed to retrieve current stage');
    }

    /**
     * Get allowed next stages for production
     */
    public function getNextStages($productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            $production = Production::with(['currentStage', 'pipeline.stages'])
                ->findOrFail($productionId);

            $currentStage = $production->currentStage;
            $pipeline = $production->pipeline;

            if (!$currentStage || !$pipeline) {
                throw new \Exception('Production stage or pipeline not found');
            }

            // Get all stages in order
            $allStages = $pipeline->stages()->orderBy('order')->get();
            $currentStageIndex = $allStages->search(function ($stage) use ($currentStage) {
                return $stage->id === $currentStage->id;
            });

            // Get next possible stages (typically next 1-2 stages)
            $nextStages = $allStages->slice($currentStageIndex + 1, 2)->values();
            
            // Also include option to go back to previous stage (for corrections)
            $previousStage = $currentStageIndex > 0 ? $allStages[$currentStageIndex - 1] : null;

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'current_stage' => [
                    'id' => $currentStage->id,
                    'name' => $currentStage->name,
                    'order' => $currentStage->order,
                ],
                'next_stages' => $nextStages->map(function ($stage) {
                    return [
                        'id' => $stage->id,
                        'name' => $stage->name,
                        'description' => $stage->description,
                        'order' => $stage->order,
                        'probability' => $stage->probability,
                        'is_produced_good_stage' => $stage->is_produced_good_stage,
                        'is_final_stage' => $stage->is_final_stage,
                        'can_advance' => true,
                    ];
                }),
                'previous_stage' => $previousStage ? [
                    'id' => $previousStage->id,
                    'name' => $previousStage->name,
                    'description' => $previousStage->description,
                    'order' => $previousStage->order,
                    'is_produced_good_stage' => $previousStage->is_produced_good_stage,
                    'is_final_stage' => $previousStage->is_final_stage,
                    'can_reverse' => true,
                ] : null,
                'pipeline_info' => [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'total_stages' => $allStages->count(),
                    'current_position' => $currentStageIndex + 1,
                ],
            ];
        }, 'Next stages retrieved successfully', 'Failed to retrieve next stages');
    }

    /**
     * Get allowed statuses for production based on workflow rules
     */
    public function getAllowedStatuses($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            // Find production manually to handle cases where route model binding fails
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }
            
            // Load production with relationships
            $production->load(['currentStage', 'pipeline', 'workflows']);
            
            // Get current workflow status
            $currentWorkflow = $production->getCurrentWorkflowStatus();
            $currentStatus = $currentWorkflow ? $currentWorkflow->status : $this->normalizeStatus($production->status);
            $currentStage = $production->currentStage;
            
            // Debug information
            $debugInfo = [
                'production_id' => $production->id,
                'production_status' => $production->status,
                'normalized_status' => $this->normalizeStatus($production->status),
                'current_workflow_status' => $currentWorkflow ? $currentWorkflow->status : null,
                'current_stage_id' => $production->current_stage_id,
                'current_stage_name' => $currentStage ? $currentStage->name : null,
            ];
            
            // Get allowed statuses based on current status and stage
            $allowedStatuses = $this->getAllowedStatusesForCurrentState($currentStatus, $currentStage);
            
            // Add stage-specific restrictions
            $allowedStatuses = $this->addStageSpecificRestrictions($allowedStatuses, $currentStage, $production);
            
            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'current_status' => $currentStatus,
                'current_stage' => $currentStage ? [
                    'id' => $currentStage->id,
                    'name' => $currentStage->name,
                    'order' => $currentStage->order,
                ] : null,
                'allowed_statuses' => $allowedStatuses,
                'workflow_info' => [
                    'has_workflow' => $currentWorkflow !== null,
                    'is_quality_checked' => $currentWorkflow ? $currentWorkflow->is_quality_checked_completed : false,
                    'can_reverse' => $currentWorkflow ? $currentWorkflow->canReverseStatus() : false,
                ],
                'debug_info' => $debugInfo, // Remove this in production
            ];
        }, 'Allowed statuses retrieved successfully', 'Failed to retrieve allowed statuses');
    }

    /**
     * Normalize status from StatusEnum to workflow status format
     */
    private function normalizeStatus($status)
    {
        $statusMapping = [
            'Pending' => 'pending',
            'In Progress' => 'in_progress',
            'Completed' => 'completed',
            'Cancelled' => 'cancelled',
            'Partial' => 'pending', // Treat Partial as pending
            'Draft' => 'pending', // Treat Draft as pending
        ];

        return $statusMapping[$status] ?? strtolower(str_replace(' ', '_', $status));
    }

    /**
     * Denormalize status from workflow status format back to StatusEnum format
     */
    private function denormalizeStatus($status)
    {
        $statusMapping = [
            'pending' => 'Pending',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'on_hold' => 'Pending', // Map on_hold back to Pending since StatusEnum doesn't have on_hold
            'quality_check' => 'Pending', // Map quality_check back to Pending
            'approved' => 'Completed', // Map approved to Completed
            'rejected' => 'Pending', // Map rejected back to Pending
        ];

        return $statusMapping[$status] ?? ucwords(str_replace('_', ' ', $status));
    }

    /**
     * Get allowed statuses based on current status and stage
     */
    private function getAllowedStatusesForCurrentState($currentStatus, $currentStage)
    {
        // Define status transition rules
        $statusTransitions = [
            'pending' => [
                [
                    'status' => 'in_progress',
                    'description' => 'Start production work',
                    'requires_quality_check' => false,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'on_hold',
                    'description' => 'Put production on hold',
                    'requires_quality_check' => false,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'cancelled',
                    'description' => 'Cancel production',
                    'requires_quality_check' => false,
                    'requires_signature' => true,
                ],
            ],
            'in_progress' => [
                [
                    'status' => 'on_hold',
                    'description' => 'Pause production temporarily',
                    'requires_quality_check' => false,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'quality_check',
                    'description' => 'Move to quality check stage',
                    'requires_quality_check' => true,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'completed',
                    'description' => 'Complete production (if no QC required)',
                    'requires_quality_check' => false,
                    'requires_signature' => true,
                ],
                [
                    'status' => 'cancelled',
                    'description' => 'Cancel production',
                    'requires_quality_check' => false,
                    'requires_signature' => true,
                ],
            ],
            'on_hold' => [
                [
                    'status' => 'in_progress',
                    'description' => 'Resume production work',
                    'requires_quality_check' => false,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'cancelled',
                    'description' => 'Cancel production',
                    'requires_quality_check' => false,
                    'requires_signature' => true,
                ],
            ],
            'quality_check' => [
                [
                    'status' => 'completed',
                    'description' => 'Approve and complete production',
                    'requires_quality_check' => true,
                    'requires_signature' => true,
                ],
                [
                    'status' => 'in_progress',
                    'description' => 'Return to production for corrections',
                    'requires_quality_check' => false,
                    'requires_signature' => false,
                ],
                [
                    'status' => 'cancelled',
                    'description' => 'Cancel production',
                    'requires_quality_check' => false,
                    'requires_signature' => true,
                ],
            ],
            'completed' => [
                // No further statuses allowed - completed is final
            ],
            'cancelled' => [
                // No further statuses allowed - cancelled is final
            ],
        ];

        return $statusTransitions[$currentStatus] ?? [];
    }

    /**
     * Add stage-specific restrictions to allowed statuses
     */
    private function addStageSpecificRestrictions($allowedStatuses, $currentStage, $production)
    {
        if (!$currentStage) {
            return $allowedStatuses;
        }

        // Stage-specific rules
        $stageRules = [
            'initial' => [
                'requires_signature' => false,
                'requires_quality_check' => false,
            ],
            'production' => [
                'requires_signature' => false,
                'requires_quality_check' => false,
            ],
            'quality_control' => [
                'requires_signature' => true,
                'requires_quality_check' => true,
            ],
            'packaging' => [
                'requires_signature' => true,
                'requires_quality_check' => false,
            ],
            'final' => [
                'requires_signature' => true,
                'requires_quality_check' => true,
            ],
        ];

        // Apply stage-specific rules
        $stageName = strtolower($currentStage->name);
        $stageRule = null;
        
        foreach ($stageRules as $ruleKey => $rule) {
            if (str_contains($stageName, $ruleKey)) {
                $stageRule = $rule;
                break;
            }
        }

        // Modify allowed statuses based on stage rules
        foreach ($allowedStatuses as &$status) {
            if ($stageRule) {
                // Override requirements based on stage
                if (isset($stageRule['requires_signature'])) {
                    $status['requires_signature'] = $stageRule['requires_signature'];
                }
                if (isset($stageRule['requires_quality_check'])) {
                    $status['requires_quality_check'] = $stageRule['requires_quality_check'];
                }
            }

            // Add stage-specific metadata
            $status['stage_context'] = [
                'current_stage_id' => $currentStage->id,
                'current_stage_name' => $currentStage->name,
                'stage_order' => $currentStage->order,
            ];
        }

        return $allowedStatuses;
    }

    /**
     * Get production consumption data grouped by stages
     */
    public function getProductionConsumption($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            // Find production manually to handle cases where route model binding fails
            $production = Production::find($id);
            
            if (!$production) {
                return response()->json([
                    'success' => false,
                    'message' => 'Production not found',
                    'error' => "Production with ID {$id} does not exist",
                ], 404);
            }

            // Load production with relationships
            $production->load(['pipeline.stages', 'currentStage']);

            // Get all consumed items for this production
            $consumedItems = ItemConsumed::with(['material', 'stage', 'consumedBy'])
                ->where('production_id', $production->id)
                ->orderBy('consumed_at', 'desc')
                ->get();

            // Group consumed items by stage
            $stagesData = [];
            $totalConsumedItems = 0;

            if ($production->pipeline && $production->pipeline->stages) {
                foreach ($production->pipeline->stages as $stage) {
                    $stageConsumedItems = $consumedItems->where('stage_id', $stage->id);
                    
                    if ($stageConsumedItems->count() > 0) {
                        $totalConsumedItems += $stageConsumedItems->count();
                        
                        $stagesData[] = [
                            'stage_id' => $stage->id,
                            'stage_name' => $stage->name,
                            'stage_order' => $stage->order,
                            'consumed_items' => $stageConsumedItems->map(function ($item) {
                                return [
                                    'material_id' => $item->material_id,
                                    'material_name' => $item->material ? ($item->material->title ?? $item->material->formula_name ?? 'Unknown Material') : 'Unknown Material',
                                    'material_code' => $item->material ? ($item->material->item_code ?? $item->material->formula_code ?? 'N/A') : 'N/A',
                                    'consumed_quantity' => $item->consumed_quantity,
                                    'unit' => $item->unit,
                                    'is_formula_item' => $item->is_formula_item,
                                    'consumed_at' => $item->consumed_at->toISOString(),
                                    'consumed_by' => $item->consumedBy ? $item->consumedBy->name : 'Unknown',
                                    'notes' => $item->notes,
                                ];
                            })->values()->toArray(),
                            'total_items' => $stageConsumedItems->count(),
                            'stage_completed_at' => $stageConsumedItems->max('consumed_at')?->toISOString(),
                        ];
                    }
                }
            }

            // Sort stages by order
            usort($stagesData, function ($a, $b) {
                return $a['stage_order'] <=> $b['stage_order'];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'total_consumed_items' => $totalConsumedItems,
                    'stages' => $stagesData,
                ],
                'production_info' => [
                    'formula_name' => $production->formulation ? $production->formulation->formula_name : 'Unknown',
                    'batch_size' => $production->no_of_quantity,
                    'status' => $production->status,
                    'consumption_completed_at' => $production->consumption_completed_at?->toISOString(),
                ],
            ]);
        }, 'Production consumption data retrieved successfully', 'Failed to retrieve production consumption data');
    }

    /**
     * Process consumed items array and create ItemConsumed records
     */
    private function processConsumedItems($production, $workflow, $consumedItems)
    {
        $totalConsumedItems = 0;
        $allFormulaItemsConsumed = true;
        $anyStockAlreadyDeducted = false;

        foreach ($consumedItems as $item) {
            // Skip items with invalid or empty consumed_quantity
            if (!isset($item['consumed_quantity']) || $item['consumed_quantity'] === '' || $item['consumed_quantity'] <= 0) {
                Log::warning("Skipping item with invalid consumed_quantity", [
                    'production_id' => $production->id,
                    'material_id' => $item['material_id'] ?? 'unknown',
                    'consumed_quantity' => $item['consumed_quantity'] ?? 'null'
                ]);
                continue;
            }

            // Validate material exists and is part of formulation if it's a formula item
            if ($item['is_formula_item']) {
                // Check if it's a raw material in the formulation ingredients
                $isInFormulation = VersionIngredient::where('raw_product_id', $item['material_id'])
                    ->where('version_id', $production->version_id)
                    ->where('is_active', 1)
                    ->exists();

                // If not in formulation ingredients, check if it's a formulation (produced good)
                if (!$isInFormulation) {
                    $isFormulation = Formulation::where('id', $item['material_id'])->exists();
                    
                    // Only throw error if it's neither a formulation ingredient nor a formulation itself
                    if (!$isFormulation) {
                        throw new \Exception("Material ID {$item['material_id']} is not part of this production's formulation");
                    }
                }
            }

            // Validate capacity and quantity if provided
            $capacity = $item['capacity'] ?? null;
            $quantityItems = $item['quantity_items'] ?? null;
            
            if ($capacity !== null && $capacity <= 0) {
                throw new \Exception("Capacity must be greater than 0");
            }
            
            if ($quantityItems !== null && $quantityItems <= 0) {
                throw new \Exception("Quantity must be greater than 0");
            }
            
            // Validate capacity * quantity <= batch size
            if ($capacity !== null && $quantityItems !== null && $production->batch_size) {
                $totalCapacity = $capacity * $quantityItems;
                if ($totalCapacity > $production->batch_size) {
                    throw new \Exception("Total capacity ({$totalCapacity} kg) exceeds batch size ({$production->batch_size} kg)");
                }
            }

            // Check available stock based on material type
            $availableStock = 0;
            $materialName = 'Unknown Material';
            $rawProduct = null;
            
            // First check if it's a raw product (including filling materials)
            $rawProduct = RawProduct::find($item['material_id']);
            if ($rawProduct) {
                // For all raw products (including filling materials), check raw material stock
                $availableStock = ProductStock::where('raw_product_id', $item['material_id'])
                    ->where('company_id', auth()->user()->company_id)
                    ->where('branch_id', auth()->user()->branch_id)
                    ->sum('quantity');
                    
                $materialName = $rawProduct->title ?? 'Unknown Material';
                $formulation = null; // Mark as not a formulation
            } else {
                // Check if it's a formulation (produced good)
                $formulation = Formulation::find($item['material_id']);
                if ($formulation) {
                    // Get production IDs for this formulation
                    $productionIds = Production::where('formula_id', $item['material_id'])
                        ->pluck('id')
                        ->toArray();
                    
                    // For formulations, check produced_goods or finished_goods stock
                    $availableStock = ProductStock::where(function($query) use ($item, $productionIds) {
                            $query->where('product_assembly_id', $item['material_id']);
                            if (!empty($productionIds)) {
                                $query->orWhereIn('production_id', $productionIds);
                            }
                        })
                        ->whereIn('stock_type', ['produced_goods', 'finish_goods', 'finished_goods'])
                        ->where('company_id', auth()->user()->company_id)
                        ->where('branch_id', auth()->user()->branch_id)
                        ->sum('quantity');
                    $materialName = $formulation->formula_name ?? $formulation->name;
                }
            }

            // Determine the required quantity for validation
            // For filling/packing materials in filling stage, consumed_quantity represents kg,
            // but stock is tracked in number of items (drums). Parse notes to get actual item count.
            $requiredQuantity = $item['consumed_quantity'];
            
            if ($rawProduct && in_array($rawProduct->product_type, ['filling-material', 'packing-material'])) {
                // Parse notes to extract number of items (drums)
                // Format: "Packing: 2 kg × 1 DRUM" - we need the "1" (number of drums)
                $notes = $item['notes'] ?? '';
                if (preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg\s*×\s*(\d+(?:\.\d+)?)\s*DRUM/i', $notes, $matches)) {
                    $requiredQuantity = floatval($matches[2]); // Number of drums
                }
            }
            
            // Only validate stock for raw materials, not for formulations
            // Formulations in filling/produced good stages represent the current production output
            // Also skip validation if stock was already deducted during production initiation
            $stockAlreadyDeducted = false;
            if (!$formulation && $availableStock < $requiredQuantity) {
                // Check if stock was already deducted during production initiation
                $alreadyDeducted = StockTransaction::where('production_id', $production->id)
                    ->where('product_id', $item['material_id'])
                    ->where('stock_type', 'raw_material')
                    ->where('quantity_change', '<', 0)
                    ->exists();
                    
                if (!$alreadyDeducted) {
                    throw new \Exception("Insufficient stock for '{$materialName}'. Available: {$availableStock}, Required: {$requiredQuantity}");
                }
                
                $stockAlreadyDeducted = true;
                $anyStockAlreadyDeducted = true;
            }

            // Create ItemConsumed record
            $itemConsumed = ItemConsumed::create([
                'production_id' => $production->id,
                'workflow_id' => $workflow->id,
                'material_id' => $item['material_id'],
                'stage_id' => $workflow->pipeline_stage_id,
                'consumed_by' => auth()->id(),
                'consumed_quantity' => $item['consumed_quantity'],
                'unit' => $item['unit'],
                'is_formula_item' => $item['is_formula_item'],
                'consumed_at' => now(),
                'notes' => $item['notes'] ?? null,
            ]);

            // 📋 LOG: ItemConsumed Record Created
            Log::info("ItemConsumed record created", [
                'production_id' => $production->id,
                'workflow_id' => $workflow->id,
                'item_consumed_id' => $itemConsumed->id,
                'material_id' => $item['material_id'],
                'material_name' => $rawProduct?->title ?? $formulation?->formula_name ?? 'Unknown',
                'consumed_quantity' => $item['consumed_quantity'],
                'unit' => $item['unit'],
                'is_formula_item' => $item['is_formula_item'],
                'stage_id' => $workflow->pipeline_stage_id,
                'consumed_by' => auth()->id()
            ]);

            // Create WorkflowItemConsumption record
            // Use the $formulation variable already fetched above
            WorkflowItemConsumption::create([
                'workflow_id' => $workflow->id,
                'raw_product_id' => $formulation ? null : $item['material_id'], // Only set if raw product
                'formula_id' => $formulation ? $item['material_id'] : $production->formula_id, // Use material_id if formulation
                'formula_version' => $production->formulationVersion ? $production->formulationVersion->version : null,
                'quantity_consumed' => $item['consumed_quantity'],
                'is_extra' => !$item['is_formula_item'], // If not formula item, it's extra
                'extra_note' => !$item['is_formula_item'] ? ($item['notes'] ?? null) : null,
            ]);

            // Deduct inventory stock from ProductStock - but skip filling materials as they're handled by handleFillingStageConsumption
            $shouldSkipStockDeduction = false;
            if ($rawProduct && in_array($rawProduct->product_type, ['filling-material', 'packing-material'])) {
                // Check if this is a filling stage - if so, skip stock deduction here as handleFillingStageConsumption will handle it
                $currentStage = $production->currentStage;
                if ($currentStage && $currentStage->is_filling_stage) {
                    $shouldSkipStockDeduction = true;
                    Log::info("Skipping stock deduction for filling material in processConsumedItems", [
                        'material_id' => $item['material_id'],
                        'material_name' => $rawProduct->title,
                        'product_type' => $rawProduct->product_type,
                        'consumed_quantity' => $item['consumed_quantity']
                    ]);
                }
            }
            
            if (!$shouldSkipStockDeduction) {
                // Determine if this is a raw product or a formulation (produced good)
                if ($formulation) {
                    // Deduct from produced goods stock (formulation)
                    $this->deductProducedGoodsStock(
                        $item['material_id'],
                        $item['consumed_quantity'],
                        $production,
                        $workflow
                    );
                } else {
                    // Deduct from raw material stock
                    $this->deductInventoryStock(
                        $item['material_id'],
                        $item['consumed_quantity'],
                        $production,
                        $workflow
                    );
                }
            }

            $totalConsumedItems++;

            // Check if all formula items are fully consumed
            if ($item['is_formula_item'] && isset($item['max_quantity'])) {
                $totalConsumedForMaterial = ItemConsumed::where('production_id', $production->id)
                    ->where('material_id', $item['material_id'])
                    ->where('is_formula_item', true)
                    ->sum('consumed_quantity');

                if ($totalConsumedForMaterial < $item['max_quantity']) {
                    $allFormulaItemsConsumed = false;
                }
            }
        }

        // Update production with total consumed items
        $production->increment('total_consumed_items', $totalConsumedItems);

        // 📋 LOG: Production Consumption Summary
        Log::info("=== PRODUCTION CONSUMPTION SUMMARY ===", [
            'production_id' => $production->id,
            'workflow_id' => $workflow->id,
            'stage_id' => $workflow->pipeline_stage_id,
            'total_consumed_items_this_stage' => $totalConsumedItems,
            'all_formula_items_consumed' => $allFormulaItemsConsumed,
            'any_stock_already_deducted' => $anyStockAlreadyDeducted,
            'production_total_consumed_items' => $production->total_consumed_items
        ]);

        // Set consumption_completed_at if all formula items are fully consumed
        if ($allFormulaItemsConsumed && !$production->consumption_completed_at) {
            $production->update(['consumption_completed_at' => now()]);
        }
        
        return ['any_stock_already_deducted' => $anyStockAlreadyDeducted];
    }

    /**
     * Deduct inventory stock from ProductStock table
     */
    private function deductInventoryStock($materialId, $quantity, $production, $workflow)
    {
        $companyId = auth()->user()->company_id;
        $branchId = auth()->user()->branch_id;

        // Get available stock records ordered by FIFO (oldest first)
        $stockRecords = ProductStock::where('raw_product_id', $materialId)
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->where('quantity', '>', 0)
            ->orderBy('created_at', 'asc')
            ->get();

        $remainingToDeduct = $quantity;

        foreach ($stockRecords as $stockRecord) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            if ($stockRecord->quantity >= $remainingToDeduct) {
                // This record has enough stock
                $stockRecord->decrement('quantity', $remainingToDeduct);
                
                // Create stock transaction record
                // ✅ FIX: Use workflow updated_at or current time for transaction date instead of hardcoded date
                $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
                
                StockTransaction::create([
                    'production_id' => $production->id,
                    'stage_id' => $workflow->pipeline_stage_id,
                    'product_id' => $materialId,
                    'stock_type' => 'raw_material',
                    'quantity_change' => -$remainingToDeduct,
                    'transaction_date' => $transactionDate,
                    'narration' => "Consumed in production batch {$production->batch_number}",
                ]);
                
                $remainingToDeduct = 0;
            } else {
                // This record doesn't have enough, deduct all and continue
                $deductedAmount = $stockRecord->quantity;
                $stockRecord->update(['quantity' => 0]);
                
                // Create stock transaction record
                // ✅ FIX: Use workflow updated_at or current time for transaction date instead of hardcoded date
                $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
                
                StockTransaction::create([
                    'production_id' => $production->id,
                    'stage_id' => $workflow->pipeline_stage_id,
                    'product_id' => $materialId,
                    'stock_type' => 'raw_material',
                    'quantity_change' => -$deductedAmount,
                    'transaction_date' => $transactionDate,
                    'narration' => "Consumed in production batch {$production->batch_number}",
                ]);
                
                $remainingToDeduct -= $deductedAmount;
            }
        }

        if ($remainingToDeduct > 0) {
            // This shouldn't happen as we check availability before, but log it
            Log::warning("Unable to fully deduct stock for material {$materialId}. Remaining: {$remainingToDeduct}");
        }
    }

    /**
     * Deduct produced goods stock from ProductStock table OR productions.no_of_quantity (for formulations/produced goods)
     */
    private function deductProducedGoodsStock($formulationId, $quantity, $production, $workflow)
    {
        $companyId = auth()->user()->company_id;
        $branchId = auth()->user()->branch_id;

        // Get production IDs for this formulation
        $productionIds = Production::withoutGlobalScopes()
            ->where('formula_id', $formulationId)
            ->pluck('id')
            ->toArray();

        // First, try to get available stock records from product_stocks (FIFO - oldest first)
        $stockRecords = ProductStock::withoutGlobalScopes()
            ->where(function($query) use ($formulationId, $productionIds) {
                $query->where('product_assembly_id', $formulationId);
                if (!empty($productionIds)) {
                    $query->orWhereIn('production_id', $productionIds);
                }
            })
            ->whereIn('stock_type', ['produced_goods', 'finish_goods', 'finished_goods', 'produced_good'])
            ->where('quantity', '>', 0)
            ->orderBy('created_at', 'asc')
            ->get();

        Log::info("Deducting produced goods stock", [
            'formulation_id' => $formulationId,
            'quantity_to_deduct' => $quantity,
            'production_ids_for_formula' => $productionIds,
            'stock_records_found' => $stockRecords->count(),
            'total_available_in_product_stocks' => $stockRecords->sum('quantity')
        ]);

        $remainingToDeduct = $quantity;

        // First, deduct from product_stocks if available
        foreach ($stockRecords as $stockRecord) {
            if ($remainingToDeduct <= 0) {
                break;
            }

            $deductAmount = min($stockRecord->quantity, $remainingToDeduct);
            $stockRecord->decrement('quantity', $deductAmount);
            
            // Create stock transaction record
            $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
            
            StockTransaction::create([
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'product_id' => null, // Formulations don't have a raw_product_id
                'stock_type' => 'produced_good',
                'quantity_change' => -$deductAmount,
                'transaction_date' => $transactionDate,
                'narration' => "Produced good (Formula ID: {$formulationId}) consumed in production batch {$production->batch_number}",
            ]);
            
            Log::info("Deducted from produced goods stock record (product_stocks)", [
                'stock_id' => $stockRecord->id,
                'batch_number' => $stockRecord->batch_number,
                'old_quantity' => $stockRecord->quantity + $deductAmount,
                'deducted' => $deductAmount,
                'new_quantity' => $stockRecord->quantity
            ]);
            
            $remainingToDeduct -= $deductAmount;
        }

        // If still remaining, deduct from productions.no_of_quantity (fallback for productions without product_stocks entries)
        if ($remainingToDeduct > 0) {
            Log::info("Fallback: Deducting from productions.no_of_quantity", [
                'formulation_id' => $formulationId,
                'remaining_to_deduct' => $remainingToDeduct
            ]);
            
            // Get productions for this formulation with available quantity (FIFO - oldest first)
            $formulaProductions = Production::withoutGlobalScopes()
                ->where('formula_id', $formulationId)
                ->where('no_of_quantity', '>', 0)
                ->whereNotIn('status', [StatusEnum::Cancelled->value, StatusEnum::Draft->value])
                ->orderBy('created_at', 'asc')
                ->get();
            
            foreach ($formulaProductions as $formulaProduction) {
                if ($remainingToDeduct <= 0) {
                    break;
                }
                
                // Skip if this production already has stock in product_stocks (already handled above)
                $hasProductStock = ProductStock::withoutGlobalScopes()
                    ->where('production_id', $formulaProduction->id)
                    ->whereIn('stock_type', ['produced_goods', 'finish_goods', 'finished_goods', 'produced_good'])
                    ->where('quantity', '>', 0)
                    ->exists();
                
                if ($hasProductStock) {
                    continue;
                }
                
                $availableQty = $formulaProduction->no_of_quantity;
                $deductAmount = min($availableQty, $remainingToDeduct);
                
                // Deduct from production's no_of_quantity
                $oldQty = $formulaProduction->no_of_quantity;
                $formulaProduction->decrement('no_of_quantity', $deductAmount);
                
                // Create stock transaction record
                $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
                
                StockTransaction::create([
                    'production_id' => $production->id,
                    'stage_id' => $workflow->pipeline_stage_id,
                    'product_id' => null,
                    'stock_type' => 'produced_good',
                    'quantity_change' => -$deductAmount,
                    'transaction_date' => $transactionDate,
                    'narration' => "Produced good (Formula ID: {$formulationId}, Source Production: {$formulaProduction->batch_number}) consumed in production batch {$production->batch_number}",
                ]);
                
                Log::info("Deducted from production no_of_quantity (fallback)", [
                    'source_production_id' => $formulaProduction->id,
                    'source_batch_number' => $formulaProduction->batch_number,
                    'old_no_of_quantity' => $oldQty,
                    'deducted' => $deductAmount,
                    'new_no_of_quantity' => $formulaProduction->no_of_quantity
                ]);
                
                $remainingToDeduct -= $deductAmount;
            }
        }

        if ($remainingToDeduct > 0) {
            Log::warning("Unable to fully deduct produced goods stock for formulation {$formulationId}. Remaining: {$remainingToDeduct}");
        } else {
            Log::info("Successfully deducted produced goods stock", [
                'formulation_id' => $formulationId,
                'total_deducted' => $quantity
            ]);
        }
    }

    /**
     * Create stock transactions based on stage flags and consumed materials
     */
    private function createStockTransactions($production, $workflow, $request)
    {
        $currentStage = $production->currentStage;
        if (!$currentStage) {
            Log::warning("No current stage found for production {$production->id}");
            return ['stock_movements' => [], 'account_transactions' => []]; // No stage information available
        }

        // Get consumed materials for this workflow
        $consumedItems = [];
        if ($request->consumed_items && is_array($request->consumed_items)) {
            $consumedItems = $request->consumed_items;
        }

        // Log stage detection for debugging
        Log::info("Stage detection for production {$production->id}", [
            'stage_id' => $currentStage->id,
            'stage_name' => $currentStage->name,
            'is_final_stage' => $currentStage->is_final_stage ?? false,
            'is_filling_stage' => $currentStage->is_filling_stage ?? false,
            'is_produced_good_stage' => $currentStage->is_produced_good_stage ?? false,
            'consumed_items_count' => count($consumedItems),
        ]);

        // Check if stage has special flags and return the results
        if ($currentStage->is_final_stage) {
            // Final stage logic
            return $this->createFinalStageTransactions($production, $workflow, $consumedItems);
        } elseif ($currentStage->is_filling_stage) {
            // Filling stage logic - creates finished goods
            return $this->createFillingStageTransactions($production, $workflow, $consumedItems);
        } elseif ($currentStage->is_produced_good_stage) {
            // Produced good stage logic
            return $this->createProducedGoodStageTransactions($production, $workflow, $consumedItems);
        } else {
            // Normal stage logic
            return $this->createNormalStageTransactions($production, $workflow, $consumedItems);
        }
    }

    /**
     * Create stock transactions for normal stage
     * NOTE: Actual stock deduction is handled by processConsumedItems()->deductInventoryStock()
     * This method only handles accounting entries to avoid duplicate stock deductions
     */
    private function createNormalStageTransactions($production, $workflow, $consumedItems)
    {
        $currentStage = $production->currentStage;
        $stockMovements = [];
        $accountTransactions = [];

        // Skip if no consumed items
        if (empty($consumedItems)) {
            return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
        }

        // ✅ FIX: Normal stages should NOT create accounting transactions
        // Only the Produced Good Stage should create accounting for the cumulative total
        // Normal stages only need to track quantity consumed for batch size updates
        $currentStageConsumed = 0;

        foreach ($consumedItems as $item) {
            $material = RawProduct::find($item['material_id']);
            if (!$material) continue;

            // Track quantity consumed for batch size calculation
            $currentStageConsumed += $item['consumed_quantity'];

            // REMOVED: Accounting entry creation - this was causing double accounting
            // Stock transactions are already created by processConsumedItems()->deductInventoryStock()
        }

        Log::info("NORMAL STAGE - No accounting transaction created (will be created at Produced Good Stage)", [
            'production_id' => $production->id,
            'stage_name' => $currentStage->name,
            'current_stage_consumed' => $currentStageConsumed,
            'note' => 'Accounting will be created cumulatively at Produced Good Stage'
        ]);

        // ✅ FIX: Update production.no_of_quantity AND batch_size to reflect additive batch size
        // Production is additive - when materials are added in ANY stage, the batch size increases
        // Example: 10kg initial batch + 5kg water in mixing stage = 15kg total batch
        // Both fields must be synchronized to prevent validation failures
        if ($currentStageConsumed > 0) {
            // ✅ FIX: Refresh production to get the latest values before calculation
            $production->refresh();

            $oldQuantity = $production->no_of_quantity;
            $oldBatchSize = $production->batch_size;
            $newBatchQuantity = $oldQuantity + $currentStageConsumed;

            $production->update([
                'no_of_quantity' => $newBatchQuantity,
                'batch_size' => $newBatchQuantity
            ]);

            Log::info("NORMAL STAGE - Updated production quantity and batch size (additive)", [
                'production_id' => $production->id,
                'old_no_of_quantity' => $oldQuantity,
                'old_batch_size' => $oldBatchSize,
                'current_stage_consumed' => $currentStageConsumed,
                'new_no_of_quantity' => $newBatchQuantity,
                'new_batch_size' => $newBatchQuantity,
                'stage_name' => $currentStage->name,
                'calculation' => "{$oldQuantity} + {$currentStageConsumed} = {$newBatchQuantity}"
            ]);
        }

        return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
    }

    /**
     * Create stock transactions for produced good stage
     * 
     * STEP 7: When "Produced Goods" Stage is Completed:
     * 7.1: Fetch Reserved Materials from production_reserves table
     * 7.2: Calculate Costs (reserved + additional materials)
     * 7.3: Update Reserves - mark as 'fully_consumed'
     * 7.4: Deduct Additional Materials (if any from modal input)
     * 7.5: Create Account Transactions
     * 7.6: Update Production Record (produced_goods_completed_at, show_in_finished_goods)
     */
    private function createProducedGoodStageTransactions($production, $workflow, $consumedItems)
    {
        $currentStage = $production->currentStage;
        $stockMovements = [];
        $accountTransactions = [];

        Log::info("=== PRODUCED GOOD STAGE TRANSACTIONS START ===", [
            'production_id' => $production->id,
            'stage_id' => $workflow->pipeline_stage_id,
            'stage_name' => $currentStage->name,
            'is_produced_good_stage' => $currentStage->is_produced_good_stage
        ]);

        // ===== STEP 7.1: Fetch Reserved Materials =====
        $reserves = ProductionReserve::where('production_id', $production->id)
            ->where('status', ProductionReserve::STATUS_RESERVED)
            ->with('rawProduct')
            ->get();

        Log::info("PRODUCED GOODS - Fetched reserved materials", [
            'production_id' => $production->id,
            'reserves_count' => $reserves->count(),
            'reserve_ids' => $reserves->pluck('id')->toArray()
        ]);

        // Get accounting accounts
        $producedGoodsAccount = $this->getAccountByConfig('produced_goods_account_id', 'manufacturing');
        $rawMaterialAccount = $this->getAccountByConfig('raw_material_stock_accounting_id', 'inventory');

        // Detailed account logging
        Log::info("PRODUCED GOODS - Account Configuration Check", [
            'production_id' => $production->id,
            'produced_goods_account_found' => $producedGoodsAccount ? true : false,
            'produced_goods_account_id' => $producedGoodsAccount ? $producedGoodsAccount->id : null,
            'produced_goods_account_name' => $producedGoodsAccount ? $producedGoodsAccount->name : 'NOT CONFIGURED',
            'raw_material_account_found' => $rawMaterialAccount ? true : false,
            'raw_material_account_id' => $rawMaterialAccount ? $rawMaterialAccount->id : null,
            'raw_material_account_name' => $rawMaterialAccount ? $rawMaterialAccount->name : 'NOT CONFIGURED'
        ]);

        // Calculate total consumed from Stage 1 to current stage
        $totalConsumed = ItemConsumed::where('production_id', $production->id)
            ->whereHas('workflow', function ($query) use ($workflow) {
                $query->where('pipeline_stage_id', '<=', $workflow->pipeline_stage_id);
            })
            ->sum('consumed_quantity');

        Log::info("PRODUCED GOODS - Consumption Calculation", [
            'production_id' => $production->id,
            'total_consumed_quantity' => $totalConsumed,
            'workflow_stage_id' => $workflow->pipeline_stage_id
        ]);

        // ✅ FIX: Calculate total batch cost from ALL consumed items (not just current stage)
        // This ensures the accounting entry reflects the true cost of all materials consumed
        $totalValue = 0;
        $allConsumedItems = ItemConsumed::where('production_id', $production->id)->get();
        foreach ($allConsumedItems as $consumed) {
            $material = RawProduct::find($consumed->material_id);
            if ($material) {
                $unitPrice = getValuatedUnitPrice($material->id, 'opening_price') ?? 0;
                $itemCost = $unitPrice * $consumed->consumed_quantity;
                $totalValue += $itemCost;
            } else {
                // Check if it's a formulation (produced good)
                $formulation = Formulation::find($consumed->material_id);
                if ($formulation) {
                    // Calculate cost based on the formulation's production cost
                    $formulaProductions = Production::where('formula_id', $consumed->material_id)->pluck('id');
                    if ($formulaProductions->isNotEmpty()) {
                        $totalFormulaCost = 0;
                        $totalFormulaQty = 0;
                        foreach ($formulaProductions as $prodId) {
                            $prodConsumed = ItemConsumed::where('production_id', $prodId)->get();
                            foreach ($prodConsumed as $pc) {
                                $rawProd = RawProduct::find($pc->material_id);
                                if ($rawProd) {
                                    $price = getValuatedUnitPrice($rawProd->id, 'opening_price');
                                    $totalFormulaCost += $price * $pc->consumed_quantity;
                                }
                            }
                            $prod = Production::find($prodId);
                            if ($prod) {
                                $totalFormulaQty += $prod->no_of_quantity ?? 0;
                            }
                        }
                        $unitCost = $totalFormulaQty > 0 ? $totalFormulaCost / $totalFormulaQty : 0;
                        $itemCost = $unitCost * $consumed->consumed_quantity;
                        $totalValue += $itemCost;
                    }
                }
            }
        }

        Log::info("PRODUCED GOODS - Total Batch Cost Calculation", [
            'production_id' => $production->id,
            'all_consumed_items_count' => $allConsumedItems->count(),
            'total_batch_cost' => $totalValue,
            'calculation_note' => 'Calculated from ALL consumed items across all stages'
        ]);

        // ✅ Process materials from current stage for stock movement display
        // This ensures we only process the materials that were actually consumed in THIS stage update
        $materialsToProcess = [];
        
        if (!empty($consumedItems)) {
            // Use materials from the current request
            foreach ($consumedItems as $item) {
                if (isset($item['material_id']) && isset($item['consumed_quantity']) && $item['consumed_quantity'] > 0) {
                    $materialsToProcess[] = [
                        'material_id' => $item['material_id'],
                        'consumed_quantity' => $item['consumed_quantity'],
                        'unit' => $item['unit'] ?? 'kg',
                        'is_formula_item' => $item['is_formula_item'] ?? false
                    ];
                }
            }
            
            Log::info("PRODUCED GOODS - Using consumed_items from current request", [
                'production_id' => $production->id,
                'consumed_items_count' => count($materialsToProcess),
                'material_ids' => array_column($materialsToProcess, 'material_id')
            ]);
        } else {
            // Fallback: If no consumed_items in request, use ItemConsumed for THIS workflow only
            $currentStageConsumed = ItemConsumed::where('production_id', $production->id)
                ->where('workflow_id', $workflow->id)
                ->get();
                
            foreach ($currentStageConsumed as $consumed) {
                $materialsToProcess[] = [
                    'material_id' => $consumed->material_id,
                    'consumed_quantity' => $consumed->consumed_quantity,
                    'unit' => $consumed->unit,
                    'is_formula_item' => $consumed->is_formula_item
                ];
            }
            
            Log::info("PRODUCED GOODS - Using ItemConsumed records for current workflow", [
                'production_id' => $production->id,
                'workflow_id' => $workflow->id,
                'consumed_items_count' => count($materialsToProcess)
            ]);
        }

        // ===== STEP 7.6: Update Production Record (MOVED HERE to execute even without materials) =====
        // This ensures production shows in finished goods report even if no additional materials were added
        $production->update([
            'produced_goods_completed_at' => now(),
            'show_in_finished_goods' => true, // NOW it appears in finished goods report!
        ]);

        Log::info("PRODUCED GOODS - Production record updated for Produced Goods stage completion", [
            'production_id' => $production->id,
            'produced_goods_completed_at' => now()->toISOString(),
            'show_in_finished_goods' => true,
        ]);

        // ===== PROCESS MATERIALS FOR STOCK MOVEMENT DISPLAY (OPTIONAL) =====
        // This loop only processes materials added at THIS stage for display purposes
        // The accounting entry below will ALWAYS be created based on ALL consumed items
        if (!empty($materialsToProcess)) {
            Log::info("PRODUCED GOODS - Processing materials added at this stage for stock movement display", [
                'production_id' => $production->id,
                'materials_count' => count($materialsToProcess)
            ]);

            foreach ($materialsToProcess as $materialData) {
                $materialId = $materialData['material_id'];
                $consumedQty = $materialData['consumed_quantity'];

                // Check if material is a raw product or a formulation (produced good)
                $material = RawProduct::find($materialId);
                $formulation = null;
                $materialName = 'Unknown Material';
                $unitCost = 0;
                $itemValue = 0;

                if ($material) {
                    // It's a raw product
                    $materialName = $material->title;
                    $unitCost = getValuatedUnitPrice($material->id, 'opening_price');
                    $itemValue = $unitCost * $consumedQty;
                    // Note: $totalValue is already calculated from ALL consumed items above

                    Log::info("PRODUCED GOODS - Raw Material Cost Calculation (Current Stage)", [
                        'production_id' => $production->id,
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'unit_cost' => $unitCost,
                        'consumed_quantity' => $consumedQty,
                        'calculated_value' => $itemValue,
                        'is_formula_item' => $materialData['is_formula_item'],
                        'note' => 'This is for display only - total batch cost already calculated'
                    ]);
                } else {
                    // Check if it's a formulation (produced good)
                    $formulation = Formulation::find($materialId);
                    if ($formulation) {
                        $materialName = $formulation->formula_name ?? $formulation->name ?? 'Produced Good';

                        // Calculate cost based on the formulation's production cost
                        // Use the average cost from ItemConsumed for productions of this formula
                        $formulaProductions = Production::where('formula_id', $materialId)->pluck('id');
                        if ($formulaProductions->isNotEmpty()) {
                            $totalFormulaCost = 0;
                            $totalFormulaQty = 0;
                            foreach ($formulaProductions as $prodId) {
                                $prodConsumed = ItemConsumed::where('production_id', $prodId)->get();
                                foreach ($prodConsumed as $consumed) {
                                    $rawProd = RawProduct::find($consumed->material_id);
                                    if ($rawProd) {
                                        $price = getValuatedUnitPrice($rawProd->id, 'opening_price');
                                        $totalFormulaCost += $price * $consumed->consumed_quantity;
                                    }
                                }
                                $prod = Production::find($prodId);
                                if ($prod) {
                                    $totalFormulaQty += $prod->no_of_quantity ?? 0;
                                }
                            }
                            $unitCost = $totalFormulaQty > 0 ? $totalFormulaCost / $totalFormulaQty : 0;
                        }

                        $itemValue = $unitCost * $consumedQty;
                        // Note: $totalValue is already calculated from ALL consumed items above

                        Log::info("PRODUCED GOODS - Formulation Cost Calculation (Current Stage)", [
                            'production_id' => $production->id,
                            'formulation_id' => $materialId,
                            'formulation_name' => $materialName,
                            'unit_cost' => $unitCost,
                            'consumed_quantity' => $consumedQty,
                            'calculated_value' => $itemValue,
                            'is_formula_item' => $materialData['is_formula_item'],
                            'note' => 'This is for display only - total batch cost already calculated'
                        ]);
                    } else {
                        Log::warning("PRODUCED GOODS - Material not found (neither raw product nor formulation)", [
                            'production_id' => $production->id,
                            'material_id' => $materialId
                        ]);
                        continue;
                    }
                }

                // Stock movements for frontend display only (no actual DB transaction)
                // Stock transactions are already created by processConsumedItems()->deductInventoryStock() or deductProducedGoodsStock()
                $stockMovements[] = [
                    'product_name' => $materialName,
                    'quantity_change' => "-" . number_format((float)$consumedQty, 4) . " " . $materialData['unit'],
                    'inventory_type' => $formulation ? 'produced_good' : 'raw_material',
                    'batch_number' => $production->batch_number ?? 'N/A',
                    'calculation_breakdown' => [
                        'unit_price' => $unitCost,
                        'quantity_consumed' => number_format((float)$consumedQty, 4),
                        'total_value' => $itemValue,
                        'formula' => 'Unit Price × Consumed Quantity = Value'
                    ]
                ];

                Log::info("PRODUCED GOODS - Material Processed (No Stock Transaction)", [
                    'production_id' => $production->id,
                    'material_id' => $materialId,
                    'material_name' => $materialName,
                    'material_type' => $formulation ? 'formulation' : 'raw_product',
                    'consumed_quantity' => $consumedQty,
                    'note' => $formulation ? 'Stock transaction already created by deductProducedGoodsStock()' : 'Stock transaction already created by deductInventoryStock()',
                    'stock_movements_count' => count($stockMovements)
                ]);
            }
        } else {
            Log::info("PRODUCED GOODS - No materials added at this stage", [
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'note' => 'Accounting entry will still be created based on ALL consumed items from previous stages'
            ]);
        }

        // ===== CREATE ACCOUNTING ENTRY (ALWAYS EXECUTED) =====
        // This creates the accounting entry based on ALL consumed items, regardless of whether
        // materials were added at this stage or not
        Log::info("=== PRODUCED GOODS - ACCOUNTING ENTRY CREATION ===", [
            'production_id' => $production->id,
            'total_value' => $totalValue,
            'has_produced_goods_account' => $producedGoodsAccount ? true : false,
            'has_raw_material_account' => $rawMaterialAccount ? true : false,
            'can_create_accounting' => $totalValue > 0 && $producedGoodsAccount && $rawMaterialAccount
        ]);

        if ($totalValue > 0 && $producedGoodsAccount && $rawMaterialAccount) {
            Log::info("PRODUCED GOODS - Creating accounting entry", [
                'production_id' => $production->id,
                'debit_account' => $producedGoodsAccount->name,
                'credit_account' => $rawMaterialAccount->name,
                'amount' => $totalValue
            ]);

            $transactionResult = $this->createAccountingEntry($production, $producedGoodsAccount, $rawMaterialAccount, $totalValue,
                "Production {$production->id} - Stage {$currentStage->name}: Produced goods created from raw materials");
            
            if ($transactionResult) {
                $accountTransactions = $transactionResult;
                Log::info("PRODUCED GOODS - Accounting entry created successfully", [
                    'production_id' => $production->id,
                    'transaction_count' => count($accountTransactions),
                    'account_transactions' => $accountTransactions
                ]);
            } else {
                Log::warning("PRODUCED GOODS - Accounting entry creation returned empty result", [
                    'production_id' => $production->id
                ]);
            }
        } elseif ($totalValue > 0) {
            // Create a placeholder transaction to indicate accounting configuration is needed
            Log::warning("PRODUCED GOODS - Accounting configuration missing", [
                'production_id' => $production->id,
                'total_value' => $totalValue,
                'produced_goods_account_configured' => $producedGoodsAccount ? true : false,
                'raw_material_account_configured' => $rawMaterialAccount ? true : false
            ]);
            
            $accountTransactions = [
                [
                    'account_name' => 'ACCOUNTING CONFIGURATION NEEDED',
                    'account_type' => 'warning',
                    'amount' => $totalValue,
                    'description' => "Please configure 'produced_goods_account_id' (manufacturing) and 'raw_material_stock_accounting_id' (inventory) in Accounting Configuration",
                    'transaction_code' => 'N/A',
                    'account_id' => null,
                    'movement_type' => 'configuration_required',
                    'inventory_effect' => 'CONFIGURE ACCOUNTS'
                ]
            ];
        }

        // ✅ FIX: Update production.no_of_quantity AND batch_size to reflect the cumulative batch size
        // Production is additive - when materials are added, the batch size increases
        // Example: 20kg initial batch + 10kg water = 30kg total batch
        // Both fields must be synchronized to prevent validation failures in downstream operations
        $totalProducedGoodsQuantity = 0;
        if (!empty($materialsToProcess)) {
            // Calculate total consumed in THIS stage from the materials we just processed
            $currentStageConsumed = array_sum(array_column($materialsToProcess, 'consumed_quantity'));
            $totalProducedGoodsQuantity = $currentStageConsumed; // The consumed materials become produced goods
            
            // Check if previous batch quantity should be included
            $previousBatchQuantity = 0;
            if (request()->has('include_previous_batch') && request()->include_previous_batch && request()->has('previous_batch_quantity')) {
                $previousBatchQuantity = floatval(request()->previous_batch_quantity);
                $previousBatchId = request()->previous_batch_id;
                
                Log::info("PRODUCED GOODS - Including previous batch quantity", [
                    'production_id' => $production->id,
                    'previous_batch_id' => $previousBatchId,
                    'previous_batch_quantity' => $previousBatchQuantity
                ]);
                
                // Deduct the used quantity from the previous batch's remaining_quantity
                if ($previousBatchId) {
                    $previousBatch = Production::find($previousBatchId);
                    if ($previousBatch) {
                        $oldRemainingQty = $previousBatch->remaining_quantity;
                        $newRemainingQty = max(0, $oldRemainingQty - $previousBatchQuantity);
                        
                        $previousBatch->update([
                            'remaining_quantity' => $newRemainingQty
                        ]);
                        
                        Log::info("PRODUCED GOODS - Updated previous batch remaining quantity", [
                            'previous_batch_id' => $previousBatchId,
                            'previous_batch_number' => $previousBatch->batch_number,
                            'old_remaining_quantity' => $oldRemainingQty,
                            'quantity_used' => $previousBatchQuantity,
                            'new_remaining_quantity' => $newRemainingQty,
                            'calculation' => "{$oldRemainingQty} - {$previousBatchQuantity} = {$newRemainingQty}"
                        ]);
                    }
                }
            }
            
            // Add the current stage consumption AND previous batch quantity to the existing batch quantity
            $newBatchQuantity = $production->no_of_quantity + $currentStageConsumed + $previousBatchQuantity;
            
            // Update BOTH no_of_quantity and batch_size to keep them synchronized
            $production->update([
                'no_of_quantity' => $newBatchQuantity,
                'batch_size' => $newBatchQuantity
            ]);
            
            Log::info("PRODUCED GOODS - Updated production quantity and batch size (additive)", [
                'production_id' => $production->id,
                'old_no_of_quantity' => $production->getOriginal('no_of_quantity'),
                'old_batch_size' => $production->getOriginal('batch_size'),
                'current_stage_consumed' => $currentStageConsumed,
                'previous_batch_quantity' => $previousBatchQuantity,
                'new_no_of_quantity' => $newBatchQuantity,
                'new_batch_size' => $newBatchQuantity,
                'stage_name' => $currentStage->name,
                'materials_processed' => count($materialsToProcess),
                'calculation' => "{$production->getOriginal('no_of_quantity')} + {$currentStageConsumed} + {$previousBatchQuantity} = {$newBatchQuantity}"
            ]);
        }

        // ✅ FIX: Create stock movement showing produced goods being added to inventory (positive quantity)
        // This was missing - while accounting entries were created, no stock movement entry was shown
        if ($totalProducedGoodsQuantity > 0) {
            // ✅ FIX: Use workflow updated_at or current time for transaction date
            $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
            
            // Create stock transaction for produced goods
            $producedGoodTransaction = StockTransaction::create([
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stock_type' => 'produced_good',
                'product_id' => null, // Produced goods may not have a specific product_id
                'quantity_change' => $totalProducedGoodsQuantity, // POSITIVE = stock increase
                'transaction_date' => $transactionDate,
                'narration' => "Production {$production->batch_number} - Stage {$currentStage->name}: {$totalProducedGoodsQuantity} kg of produced goods created from raw materials"
            ]);
            
            // Get the finished good/product name for display
            $finishedGoodName = 'Produced Goods';
            if ($production->formulation) {
                $finishedGoodName = $production->formulation->formula_name ?? 'Produced Goods';
            } elseif ($production->productAssembly) {
                $finishedGoodName = $production->productAssembly->title ?? 'Produced Goods';
            }
            
            // Add to stock movements for frontend - this shows the positive inventory increase
            $stockMovements[] = [
                'product_name' => $finishedGoodName,
                'quantity_change' => "+{$totalProducedGoodsQuantity} kg",
                'inventory_type' => 'produced_good',
                'batch_number' => $production->batch_number ?? 'N/A',
                'transaction_id' => $producedGoodTransaction->id,
                'calculation_breakdown' => [
                    'quantity_produced' => $totalProducedGoodsQuantity,
                    'total_cost' => $totalValue,
                    'unit_cost' => $totalValue > 0 && $totalProducedGoodsQuantity > 0 ? round($totalValue / $totalProducedGoodsQuantity, 2) : 0,
                    'formula' => 'Total Cost ÷ Quantity = Unit Cost'
                ]
            ];
            
            Log::info("PRODUCED GOODS - Stock movement created for produced goods", [
                'production_id' => $production->id,
                'produced_goods_quantity' => $totalProducedGoodsQuantity,
                'transaction_id' => $producedGoodTransaction->id,
                'stock_movements_count' => count($stockMovements)
            ]);
        }

        // ===== STEP 7.3: Update Reserves - Mark as Fully Consumed =====
        if ($reserves->isNotEmpty()) {
            $reservesCost = 0;
            foreach ($reserves as $reserve) {
                // Calculate reserve cost
                if ($reserve->rawProduct) {
                    $unitPrice = getValuatedUnitPrice($reserve->raw_product_id, 'opening_price') ?? 0;
                    $reservesCost += $reserve->reserved_quantity * $unitPrice;
                }

                // Mark reserve as fully consumed
                $reserve->update([
                    'status' => ProductionReserve::STATUS_FULLY_CONSUMED,
                    'consumed_quantity' => $reserve->reserved_quantity,
                    'consumed_at' => now(),
                ]);

                Log::info("PRODUCED GOODS - Reserve marked as fully consumed", [
                    'production_id' => $production->id,
                    'reserve_id' => $reserve->id,
                    'raw_product_id' => $reserve->raw_product_id,
                    'reserved_quantity' => $reserve->reserved_quantity,
                    'consumed_quantity' => $reserve->reserved_quantity,
                ]);
            }

            Log::info("PRODUCED GOODS - All reserves updated", [
                'production_id' => $production->id,
                'reserves_updated' => $reserves->count(),
                'total_reserves_cost' => $reservesCost,
            ]);
        }

        // Note: Production record update already executed at the beginning of this method
        // to ensure show_in_finished_goods is set even if no materials were processed

        Log::info("=== PRODUCED GOOD STAGE TRANSACTIONS COMPLETE ===", [
            'production_id' => $production->id,
            'stock_movements_count' => count($stockMovements),
            'account_transactions_count' => count($accountTransactions),
            'total_value' => $totalValue,
            'updated_production_quantity' => $production->no_of_quantity,
            'reserves_consumed' => $reserves->count(),
        ]);

        return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
    }

    /**
     * Create stock transactions for filling stage
     * This handles packaging/filling where finished goods are created
     */
    private function createFillingStageTransactions($production, $workflow, $consumedItems)
    {
        $currentStage = $production->currentStage;
        $stockMovements = [];
        $accountTransactions = [];

        Log::info("=== FILLING STAGE (FINISHED GOODS) TRANSACTIONS START ===", [
            'production_id' => $production->id,
            'stage_id' => $workflow->pipeline_stage_id,
            'stage_name' => $currentStage->name,
            'is_filling_stage' => $currentStage->is_filling_stage,
            'batch_number' => $production->batch_number
        ]);

        // Get accounting accounts
        $finishedGoodsAccount = $this->getAccountByConfig('finish_goods_account_id', 'manufacturing');
        $producedGoodsAccount = $this->getAccountByConfig('produced_goods_account_id', 'manufacturing');

        // Detailed account logging
        Log::info("FILLING STAGE - Account Configuration Check", [
            'production_id' => $production->id,
            'finished_goods_account_found' => $finishedGoodsAccount ? true : false,
            'finished_goods_account_id' => $finishedGoodsAccount ? $finishedGoodsAccount->id : null,
            'finished_goods_account_name' => $finishedGoodsAccount ? $finishedGoodsAccount->name : 'NOT CONFIGURED',
            'produced_goods_account_found' => $producedGoodsAccount ? true : false,
            'produced_goods_account_id' => $producedGoodsAccount ? $producedGoodsAccount->id : null,
            'produced_goods_account_name' => $producedGoodsAccount ? $producedGoodsAccount->name : 'NOT CONFIGURED'
        ]);

        // Calculate total materials consumed up to filling stage
        $totalMaterialConsumed = ProductionStageConsumption::where('production_id', $production->id)
            ->where('is_consumed', true)
            ->sum('quantity');

        Log::info("FILLING STAGE - Material Consumption Calculation", [
            'production_id' => $production->id,
            'total_material_consumed' => $totalMaterialConsumed
        ]);

        // Get the production's finished good (formulation or product assembly)
        $finishedGood = $production->formulation ?? $production->productAssembly;
        
        if (!$finishedGood || !$finishedGood->id) {
            Log::warning("FILLING STAGE - No formulation or product assembly found", [
                'production_id' => $production->id,
                'formulation_id' => $production->formulation_id,
                'product_assembly_id' => $production->product_assembly_id
            ]);
            return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
        }

        Log::info("FILLING STAGE - Finished Good Identified", [
            'production_id' => $production->id,
            'finished_good_id' => $finishedGood->id,
            'finished_good_type' => $finishedGood instanceof ProductAssembly ? 'ProductAssembly' : 'Formulation',
            'finished_good_name' => $finishedGood->formula_name ?? $finishedGood->title ?? 'Unknown'
        ]);

        // The finished good quantity is based on the batch size or total consumed
        $finishedGoodQuantity = $production->batch_size ?? $totalMaterialConsumed;

        Log::info("FILLING STAGE - Quantity Calculation", [
            'production_id' => $production->id,
            'batch_size' => $production->batch_size,
            'total_material_consumed' => $totalMaterialConsumed,
            'calculated_finished_good_quantity' => $finishedGoodQuantity
        ]);

        // Skip if no quantity to create
        if ($finishedGoodQuantity <= 0) {
            Log::info("FILLING STAGE - No quantity to create", [
                'production_id' => $production->id,
                'finished_good_quantity' => $finishedGoodQuantity
            ]);
            return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
        }

        // Store finished goods directly in ProductStock table
        // No need to create RawProduct entry - use product_assembly_id or formulation reference
        
        Log::info("FILLING STAGE - Creating/Updating ProductStock", [
            'production_id' => $production->id,
            'batch_number' => $production->batch_number,
            'finished_good_id' => $finishedGood->id,
            'finished_good_type' => $finishedGood instanceof ProductAssembly ? 'ProductAssembly' : 'Formulation',
            'quantity_to_add' => $finishedGoodQuantity,
            'stock_type' => 'finish_goods'
        ]);
        
        // Check if stock record already exists
        $existingStock = ProductStock::where([
            'production_id' => $production->id,
            'batch_number' => $production->batch_number,
            'stock_type' => 'finish_goods'
        ])->first();
        
        if ($existingStock) {
            Log::info("FILLING STAGE - Found existing ProductStock", [
                'production_id' => $production->id,
                'product_stock_id' => $existingStock->id,
                'current_quantity' => $existingStock->quantity,
                'quantity_to_add' => $finishedGoodQuantity,
                'new_quantity' => $existingStock->quantity + $finishedGoodQuantity
            ]);
        } else {
            Log::info("FILLING STAGE - Creating new ProductStock", [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'initial_quantity' => $finishedGoodQuantity
            ]);
        }
        
        // Create or update ProductStock record for finished goods
        $productStock = ProductStock::firstOrCreate(
            [
                'production_id' => $production->id,
                'product_assembly_id' => $finishedGood instanceof ProductAssembly ? $finishedGood->id : null,
                'batch_number' => $production->batch_number,
                'stock_type' => 'finish_goods',
                'company_id' => auth()->user()->company_id,
                'branch_id' => auth()->user()->branch_id,
            ],
            [
                'quantity' => 0,
                'stock_status' => 'in_stock',
            ]
        );
        
        // Increment the quantity
        $oldQuantity = $productStock->quantity;
        $productStock->increment('quantity', $finishedGoodQuantity);
        $productStock->refresh(); // Get the updated quantity
        
        Log::info("FILLING STAGE - ProductStock Updated", [
            'production_id' => $production->id,
            'product_stock_id' => $productStock->id,
            'old_quantity' => $oldQuantity,
            'quantity_added' => $finishedGoodQuantity,
            'new_quantity' => $productStock->quantity,
            'batch_number' => $productStock->batch_number
        ]);
        
        // Create stock transaction without product_id (for finished goods from formulations)
        // ✅ FIX: Use workflow updated_at or current time for transaction date instead of hardcoded date
        $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
        
        $finishedGoodTransaction = StockTransaction::create([
            'production_id' => $production->id,
            'stage_id' => $workflow->pipeline_stage_id,
            'stock_type' => 'finished_good',
            'product_id' => null, // Nullable for finished goods
            'quantity_change' => $finishedGoodQuantity,
            'transaction_date' => $transactionDate,
            'narration' => "Production {$production->batch_number} - Filling Complete: {$finishedGoodQuantity} kg of " . ($finishedGood->formula_name ?? $finishedGood->title ?? 'Finished Good') . " created"
        ]);

        Log::info("FILLING STAGE - Finished Good Stock Created", [
            'production_id' => $production->id,
            'product_stock_id' => $productStock->id,
            'finished_good_transaction_id' => $finishedGoodTransaction->id,
            'quantity_created' => $finishedGoodQuantity,
            'new_total_quantity' => $productStock->quantity
        ]);
        
        // ✅ FIX: Calculate total cost including both material cost and packaging costs
        // Material cost: Calculate based on actual material used in filling
        $materialCostPerKg = 0;
        $totalMaterialConsumedPrevStages = ProductionStageConsumption::where('production_id', $production->id)
            ->where('is_consumed', true)
            ->sum('quantity');
        
        $totalPreviousStageCost = ProductionStageConsumption::where('production_id', $production->id)
            ->where('is_consumed', true)
            ->get()
            ->sum(function ($consumption) {
                $material = $consumption->consumable ?? $consumption->material;
                if ($material) {
                    $pricePerKg = getValuatedUnitPrice($material->id, 'opening_price');
                    return $consumption->quantity * $pricePerKg;
                }
                return 0;
            });
        
        // Calculate cost per kg from previous stages
        if ($totalMaterialConsumedPrevStages > 0) {
            $materialCostPerKg = $totalPreviousStageCost / $totalMaterialConsumedPrevStages;
        }
        
        // Calculate material cost for the quantity being filled
        $totalFilledQuantity = 0;
        $totalPackagingCost = 0;
        $packagingDetails = [];
        
        if (!empty($consumedItems)) {
            foreach ($consumedItems as $item) {
                $itemQuantity = floatval($item['consumed_quantity']);
                $totalFilledQuantity += $itemQuantity;
                
                // Calculate packaging cost
                $packagingMaterial = RawProduct::find($item['material_id']);
                $materialName = $packagingMaterial ? $packagingMaterial->title : 'Unknown';
                $materialProductType = $packagingMaterial ? $packagingMaterial->product_type : null;
                
                Log::info("FILLING STAGE - Processing packaging item", [
                    'production_id' => $production->id,
                    'material_id' => $item['material_id'],
                    'material_name' => $materialName,
                    'product_type' => $materialProductType,
                    'consumed_quantity' => $itemQuantity,
                    'notes' => $item['notes'] ?? null,
                    'is_packaging_type' => $packagingMaterial && in_array($materialProductType, ['filling-material', 'packing-material'])
                ]);
                
                // Check if material is a packaging type
                if ($packagingMaterial && in_array($materialProductType, ['filling-material', 'packing-material'])) {
                    // Parse number of items from notes
                    $numberOfItems = $itemQuantity; // Default
                    if (isset($item['notes']) && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*(?:items?|kg)\s*×\s*(\d+(?:\.\d+)?)\s*(\w+)/', $item['notes'], $matches)) {
                        // ✅ FIX: Check for all container types (DRUM, BAG, CONTAINER, TUB, PAIL, BOTTLE, CAN)
                        // The second number is the container count for all these types
                        if (preg_match('/(DRUM|BAG|CONTAINER|TUB|PAIL|BOTTLE|CAN|ITEM)/i', $matches[3])) {
                            $numberOfItems = floatval($matches[2]); // Second number is the container count
                        } else {
                            $numberOfItems = floatval($matches[1]); // First number is the item count (fallback)
                        }
                    }

                    $packagingCostPerItem = getValuatedUnitPrice($packagingMaterial->id, 'opening_price');
                    $itemPackagingCost = $numberOfItems * $packagingCostPerItem;
                    $totalPackagingCost += $itemPackagingCost;
                    
                    $packagingDetails[] = [
                        'material_name' => $materialName,
                        'number_of_items' => $numberOfItems,
                        'cost_per_item' => $packagingCostPerItem,
                        'total_cost' => $itemPackagingCost
                    ];
                } else {
                    // ✅ FIX: Even if material is not packaging type, try to extract drum info from notes
                    // and look up the drum/container cost from the system
                    if (isset($item['notes']) && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*(?:items?|kg)\s*×\s*(\d+(?:\.\d+)?)\s*(\w+)/', $item['notes'], $matches)) {
                        $capacityPerItem = floatval($matches[1]);
                        $numberOfItems = floatval($matches[2]);
                        $containerType = trim($matches[3]); // e.g., "DRUM", "BUCKET", etc.
                        
                        Log::info("FILLING STAGE - Parsed container info from notes", [
                            'production_id' => $production->id,
                            'capacity_per_item' => $capacityPerItem,
                            'number_of_items' => $numberOfItems,
                            'container_type' => $containerType
                        ]);
                        
                        // Try to find a packaging material matching the container type
                        $containerMaterial = RawProduct::where(function($q) use ($containerType) {
                            $q->where('title', 'LIKE', "%{$containerType}%")
                              ->orWhere('title', 'LIKE', "%Drum%")
                              ->orWhere('title', 'LIKE', "%Container%")
                              ->orWhere('title', 'LIKE', "%Bucket%");
                        })
                        ->whereIn('product_type', ['filling-material', 'packing-material'])
                        ->first();
                        
                        if ($containerMaterial) {
                            $packagingCostPerItem = getValuatedUnitPrice($containerMaterial->id, 'opening_price');
                            $itemPackagingCost = $numberOfItems * $packagingCostPerItem;
                            $totalPackagingCost += $itemPackagingCost;
                            
                            $packagingDetails[] = [
                                'material_name' => $containerMaterial->title,
                                'number_of_items' => $numberOfItems,
                                'cost_per_item' => $packagingCostPerItem,
                                'total_cost' => $itemPackagingCost,
                                'source' => 'auto_detected_from_notes'
                            ];
                            
                            Log::info("FILLING STAGE - Found container material", [
                                'production_id' => $production->id,
                                'container_material_id' => $containerMaterial->id,
                                'container_material_name' => $containerMaterial->title,
                                'cost_per_item' => $packagingCostPerItem,
                                'total_packaging_cost' => $itemPackagingCost
                            ]);
                        } else {
                            Log::warning("FILLING STAGE - No container material found in system", [
                                'production_id' => $production->id,
                                'container_type' => $containerType,
                                'suggestion' => 'Create a raw product with product_type = filling-material or packing-material'
                            ]);
                        }
                    }
                }
            }
        }
        
        Log::info("FILLING STAGE - Packaging cost summary", [
            'production_id' => $production->id,
            'total_packaging_cost' => $totalPackagingCost,
            'packaging_details' => $packagingDetails
        ]);

        // ✅ FIX: Calculate material cost from ALL consumed items EXCEPT filling/packing materials
        // Filling/packing materials are counted separately in packaging cost to avoid double-counting
        $materialCost = 0;
        $allConsumedItems = ItemConsumed::where('production_id', $production->id)->get();
        $excludedFillingMaterials = [];

        foreach ($allConsumedItems as $consumed) {
            $material = RawProduct::find($consumed->material_id);
            if ($material) {
                // ✅ SKIP filling-material and packing-material items - they're counted in packaging cost
                if (in_array($material->product_type, ['filling-material', 'packing-material'])) {
                    $excludedFillingMaterials[] = [
                        'material_id' => $material->id,
                        'material_name' => $material->title,
                        'product_type' => $material->product_type,
                        'consumed_quantity' => $consumed->consumed_quantity,
                        'note' => 'Excluded from material cost - counted in packaging cost'
                    ];
                    continue; // Skip this item
                }

                $unitPrice = getValuatedUnitPrice($material->id, 'opening_price') ?? 0;
                $itemCost = $unitPrice * $consumed->consumed_quantity;
                $materialCost += $itemCost;
            } else {
                // Check if it's a formulation (produced good)
                $formulation = Formulation::find($consumed->material_id);
                if ($formulation) {
                    // Calculate cost based on the formulation's production cost
                    $formulaProductions = Production::where('formula_id', $consumed->material_id)->pluck('id');
                    if ($formulaProductions->isNotEmpty()) {
                        $totalFormulaCost = 0;
                        $totalFormulaQty = 0;
                        foreach ($formulaProductions as $prodId) {
                            $prodConsumed = ItemConsumed::where('production_id', $prodId)->get();
                            foreach ($prodConsumed as $pc) {
                                $rawProd = RawProduct::find($pc->material_id);
                                if ($rawProd) {
                                    $price = getValuatedUnitPrice($rawProd->id, 'opening_price');
                                    $totalFormulaCost += $price * $pc->consumed_quantity;
                                }
                            }
                            $prod = Production::find($prodId);
                            if ($prod) {
                                $totalFormulaQty += $prod->no_of_quantity ?? 0;
                            }
                        }
                        $unitCost = $totalFormulaQty > 0 ? $totalFormulaCost / $totalFormulaQty : 0;
                        $itemCost = $unitCost * $consumed->consumed_quantity;
                        $materialCost += $itemCost;
                    }
                }
            }
        }

        Log::info("FILLING STAGE - Excluded filling materials from material cost", [
            'production_id' => $production->id,
            'excluded_count' => count($excludedFillingMaterials),
            'excluded_materials' => $excludedFillingMaterials
        ]);

        // ✅ FIX: Calculate proportional material cost based on filled quantity vs batch size
        // If only partial batch is filled (e.g., 18kg out of 30kg), transfer only proportional cost
        $batchSize = $production->batch_size ?? $production->no_of_quantity ?? 0;
        $proportionalMaterialCost = $materialCost; // Default to full cost

        if ($batchSize > 0 && $totalFilledQuantity > 0 && $totalFilledQuantity < $batchSize) {
            $fillingRatio = $totalFilledQuantity / $batchSize;
            $proportionalMaterialCost = $materialCost * $fillingRatio;

            Log::info("FILLING STAGE - Proportional Cost Calculation", [
                'production_id' => $production->id,
                'batch_size' => $batchSize,
                'total_filled_quantity' => $totalFilledQuantity,
                'filling_ratio' => round($fillingRatio, 4),
                'full_material_cost' => round($materialCost, 2),
                'proportional_material_cost' => round($proportionalMaterialCost, 2),
                'cost_remaining_in_produced_goods' => round($materialCost - $proportionalMaterialCost, 2),
                'formula' => "{$materialCost} AED × ({$totalFilledQuantity} kg / {$batchSize} kg) = {$proportionalMaterialCost} AED"
            ]);
        } else if ($totalFilledQuantity >= $batchSize) {
            // Full batch filled - transfer full cost
            Log::info("FILLING STAGE - Full Batch Filled", [
                'production_id' => $production->id,
                'batch_size' => $batchSize,
                'total_filled_quantity' => $totalFilledQuantity,
                'transferring_full_cost' => round($materialCost, 2)
            ]);
        }

        // Total cost = Proportional material cost + Packaging costs
        $totalCost = $proportionalMaterialCost + $totalPackagingCost;

        Log::info("FILLING STAGE - Cost Calculation Breakdown", [
            'production_id' => $production->id,
            'all_consumed_items_count' => $allConsumedItems->count(),
            'excluded_filling_materials_count' => count($excludedFillingMaterials),
            'full_material_cost' => round($materialCost, 2),
            'proportional_material_cost' => round($proportionalMaterialCost, 2),
            'total_packaging_cost' => round($totalPackagingCost, 2),
            'total_cost' => round($totalCost, 2),
            'calculation_note' => 'Proportional material cost based on filled quantity / batch size',
            'formula' => "{$proportionalMaterialCost} AED materials + {$totalPackagingCost} AED packaging = {$totalCost} AED"
        ]);

        // Add to stock movements for frontend (after cost calculation)
        $stockMovements[] = [
            'product_name' => $finishedGood->formula_name ?? $finishedGood->title ?? 'Finished Good',
            'quantity_change' => "+{$finishedGoodQuantity} kg",
            'inventory_type' => 'finished_good',
            'batch_number' => $production->batch_number ?? 'N/A',
            'transaction_id' => $finishedGoodTransaction->id,
            'calculation_breakdown' => [
                'unit_cost' => $totalCost > 0 ? round($totalCost / $finishedGoodQuantity, 2) : 0,
                'quantity_produced' => $finishedGoodQuantity,
                'total_cost' => $totalCost,
                'formula' => 'Total Cost ÷ Quantity = Unit Cost'
            ]
        ];

        // Handle stock reduction for consumed items in filling stage
        // consumed_items represents finished goods being consumed/packed during filling
        if (!empty($consumedItems)) {
            Log::info("FILLING STAGE - Processing consumed items for packaging", [
                'production_id' => $production->id,
                'consumed_items_count' => count($consumedItems)
            ]);

            $consumptionResult = $this->handleFillingStageConsumption($production, $workflow, $consumedItems);
            if (isset($consumptionResult['stock_movements'])) {
                $stockMovements = array_merge($stockMovements, $consumptionResult['stock_movements']);
                Log::info("FILLING STAGE - Consumption movements added", [
                    'production_id' => $production->id,
                    'additional_movements_count' => count($consumptionResult['stock_movements']),
                    'total_movements_count' => count($stockMovements)
                ]);
            }
        }
        
        Log::info("FILLING STAGE - Stock creation completed successfully", [
            'production_id' => $production->id,
            'product_stock_id' => $productStock->id,
            'finished_good_id' => $finishedGood->id,
            'finished_good_type' => $finishedGood instanceof ProductAssembly ? 'ProductAssembly' : 'Formulation',
            'quantity' => $finishedGoodQuantity,
            'batch_number' => $production->batch_number
        ]);

        // ===== CREATE PRODUCTION FILLING RECORDS =====
        // Create filling records from consumed items to track containers/drums used
        if (!empty($consumedItems)) {
            Log::info("FILLING STAGE - Creating ProductionFilling records", [
                'production_id' => $production->id,
                'consumed_items_count' => count($consumedItems)
            ]);

            foreach ($consumedItems as $item) {
                // Extract container info from notes (e.g., "Packing: 20 kg × 5 DRUM")
                if (isset($item['notes']) && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*(?:items?|kg)\s*×\s*(\d+(?:\.\d+)?)\s*(\w+)/', $item['notes'], $matches)) {
                    $capacityPerContainer = floatval($matches[1]);
                    $numberOfContainers = floatval($matches[2]);
                    $containerType = trim($matches[3]);

                    // Try to find the container/drum material in raw_products
                    $containerMaterial = RawProduct::where('id', $item['material_id'])->first();

                    if (!$containerMaterial) {
                        // Fallback: Try to find by matching container type name
                        $containerMaterial = RawProduct::where(function($q) use ($containerType) {
                            $q->where('title', 'LIKE', "%{$containerType}%")
                              ->orWhere('title', 'LIKE', "%Drum%")
                              ->orWhere('title', 'LIKE', "%Container%")
                              ->orWhere('title', 'LIKE', "%Bucket%")
                              ->orWhere('title', 'LIKE', "%Bag%");
                        })
                        ->first();
                    }

                    $containerMaterialId = $containerMaterial ? $containerMaterial->id : null;
                    $unitPrice = $containerMaterial ? getValuatedUnitPrice($containerMaterial->id, 'opening_price') : 0;

                    // Create ProductionFilling record
                    \App\Models\Manufacturing\ProductionFilling::create([
                        'production_id' => $production->id,
                        'filling_id' => null, // No manual filling record, created via stage completion
                        'product_assembly_id' => $finishedGood instanceof ProductAssembly ? $finishedGood->id : null,
                        'batch_number' => $production->batch_number,
                        'raw_product_id' => $containerMaterialId,
                        'unit_id' => null, // Optional
                        'capacity' => $capacityPerContainer,
                        'filling_quantity' => $capacityPerContainer * $numberOfContainers, // Total kg filled
                        'required_quantity' => $numberOfContainers, // Number of containers
                        'unit_price' => $unitPrice,
                        'retail_price' => $unitPrice * 1.2, // Default markup, can be adjusted
                        'total_cost' => $unitPrice * $numberOfContainers,
                        'has_segregation' => 0,
                        'company_id' => auth()->user()->company_id ?? 1,
                        'branch_id' => auth()->user()->branch_id ?? 1,
                    ]);

                    Log::info("FILLING STAGE - ProductionFilling record created", [
                        'production_id' => $production->id,
                        'batch_number' => $production->batch_number,
                        'container_type' => $containerType,
                        'capacity' => $capacityPerContainer,
                        'number_of_containers' => $numberOfContainers,
                        'total_filled' => $capacityPerContainer * $numberOfContainers,
                        'container_material_id' => $containerMaterialId
                    ]);
                }
            }
        }

        Log::info("=== FILLING STAGE - ACCOUNTING ENTRY CREATION ===", [
            'production_id' => $production->id,
            'batch_size' => $batchSize,
            'total_filled_quantity' => $totalFilledQuantity,
            'full_material_cost' => round($materialCost, 2),
            'proportional_material_cost' => round($proportionalMaterialCost, 2),
            'packaging_cost' => round($totalPackagingCost, 2),
            'total_cost' => round($totalCost, 2),
            'has_finished_goods_account' => $finishedGoodsAccount ? true : false,
            'has_produced_goods_account' => $producedGoodsAccount ? true : false,
            'can_create_accounting' => $totalCost > 0 && $finishedGoodsAccount && $producedGoodsAccount
        ]);

        // ✅ FIX: Create separate accounting entries for material cost and packaging cost
        // 1. Transfer PROPORTIONAL material cost from Produced Goods to Finished Goods (based on filled qty)
        // 2. Transfer packaging cost from Raw Materials (Inventory - Items) to Finished Goods
        if ($totalCost > 0 && $finishedGoodsAccount && $producedGoodsAccount) {
            $accountTransactions = [];

            // ENTRY 1: Transfer proportional material cost from Produced Goods to Finished Goods
            if ($proportionalMaterialCost > 0) {
                Log::info("FILLING STAGE - Creating accounting entry for proportional material cost", [
                    'production_id' => $production->id,
                    'debit_account' => $finishedGoodsAccount->name,
                    'credit_account' => $producedGoodsAccount->name,
                    'full_material_cost' => round($materialCost, 2),
                    'proportional_amount' => round($proportionalMaterialCost, 2),
                    'remaining_in_produced_goods' => round($materialCost - $proportionalMaterialCost, 2)
                ]);

                $materialTransactionResult = $this->createAccountingEntry(
                    $production,
                    $finishedGoodsAccount,
                    $producedGoodsAccount,
                    $proportionalMaterialCost,
                    "Production {$production->batch_number} - Filling Stage: Material cost transferred from produced goods"
                );

                if ($materialTransactionResult) {
                    $accountTransactions = array_merge($accountTransactions, $materialTransactionResult);
                    Log::info("FILLING STAGE - Proportional material cost accounting entry created successfully", [
                        'production_id' => $production->id,
                        'proportional_material_cost' => round($proportionalMaterialCost, 2),
                        'full_material_cost' => round($materialCost, 2),
                        'transaction_count' => count($materialTransactionResult)
                    ]);
                }
            }

            // ENTRY 2: Transfer packaging cost from Raw Materials (Inventory - Items) to Finished Goods
            if ($totalPackagingCost > 0) {
                $rawMaterialAccount = $this->getAccountByConfig('raw_material_stock_accounting_id', 'inventory');

                if ($rawMaterialAccount) {
                    Log::info("FILLING STAGE - Creating accounting entry for packaging cost", [
                        'production_id' => $production->id,
                        'debit_account' => $finishedGoodsAccount->name,
                        'credit_account' => $rawMaterialAccount->name,
                        'amount' => $totalPackagingCost
                    ]);

                    $packagingTransactionResult = $this->createAccountingEntry(
                        $production,
                        $finishedGoodsAccount,
                        $rawMaterialAccount,
                        $totalPackagingCost,
                        "Production {$production->batch_number} - Filling Stage: Packaging cost transferred from inventory"
                    );

                    if ($packagingTransactionResult) {
                        $accountTransactions = array_merge($accountTransactions, $packagingTransactionResult);
                        Log::info("FILLING STAGE - Packaging cost accounting entry created successfully", [
                            'production_id' => $production->id,
                            'packaging_cost' => $totalPackagingCost,
                            'transaction_count' => count($packagingTransactionResult)
                        ]);
                    }
                } else {
                    Log::warning("FILLING STAGE - Raw material account not found for packaging cost", [
                        'production_id' => $production->id,
                        'packaging_cost' => $totalPackagingCost
                    ]);
                }
            }

            if (!empty($accountTransactions)) {
                Log::info("FILLING STAGE - All accounting entries created successfully", [
                    'production_id' => $production->id,
                    'total_transaction_count' => count($accountTransactions),
                    'total_cost' => round($totalCost, 2),
                    'full_material_cost' => round($materialCost, 2),
                    'proportional_material_cost' => round($proportionalMaterialCost, 2),
                    'packaging_cost' => round($totalPackagingCost, 2),
                    'cost_remaining_in_produced_goods' => round($materialCost - $proportionalMaterialCost, 2)
                ]);
            } else {
                Log::warning("FILLING STAGE - No accounting entries were created", [
                    'production_id' => $production->id
                ]);
            }
        } elseif ($totalCost > 0) {
            Log::warning("FILLING STAGE - Accounting configuration missing", [
                'production_id' => $production->id,
                'total_cost' => $totalCost,
                'finished_goods_account_configured' => $finishedGoodsAccount ? true : false,
                'produced_goods_account_configured' => $producedGoodsAccount ? true : false
            ]);
            
            $accountTransactions = [
                [
                    'account_name' => 'ACCOUNTING CONFIGURATION NEEDED',
                    'account_type' => 'warning',
                    'amount' => $totalCost,
                    'description' => "Please configure 'finish_goods_account_id' and 'produced_goods_account_id' (manufacturing) in Accounting Configuration",
                    'transaction_code' => 'N/A',
                    'account_id' => null,
                    'movement_type' => 'configuration_required',
                    'inventory_effect' => 'CONFIGURE ACCOUNTS'
                ]
            ];
        }

        // ===== STEP 7.9: Update Production Record for Filling Stage Completion =====
        // Check if this is the last stage in the pipeline
        $pipelineStages = PipelineStage::where('pipeline_id', $production->pipeline_id)
            ->orderBy('order', 'desc')
            ->first();
        
        $isLastStage = $pipelineStages && $pipelineStages->id === $currentStage->id;

        $production->update([
            'filling_completed_at' => now(),
        ]);

        // If this is the last stage, mark production as fully completed
        if ($isLastStage) {
            $production->update([
                'status' => StatusEnum::Completed->value,
            ]);
            
            Log::info("FILLING STAGE - Production marked as COMPLETED (last stage)", [
                'production_id' => $production->id,
                'filling_completed_at' => now()->toISOString(),
                'is_last_stage' => true,
            ]);
        } else {
            Log::info("FILLING STAGE - Production record updated for Filling stage completion", [
                'production_id' => $production->id,
                'filling_completed_at' => now()->toISOString(),
                'is_last_stage' => false,
            ]);
        }

        Log::info("=== FILLING STAGE (FINISHED GOODS) TRANSACTIONS COMPLETE ===", [
            'production_id' => $production->id,
            'stock_movements_count' => count($stockMovements),
            'account_transactions_count' => count($accountTransactions),
            'batch_size' => $batchSize,
            'total_filled_quantity' => $totalFilledQuantity,
            'full_material_cost' => round($materialCost, 2),
            'proportional_material_cost' => round($proportionalMaterialCost, 2),
            'packaging_cost' => round($totalPackagingCost, 2),
            'total_cost' => round($totalCost, 2),
            'cost_remaining_in_produced_goods' => round($materialCost - $proportionalMaterialCost, 2),
            'finished_good_quantity' => $finishedGoodQuantity,
            'filling_completed_at' => $production->filling_completed_at,
        ]);

        return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
    }

    /**
     * Handle stock reduction for consumed items in filling stage
     * In filling stage, consumed_items represents finished goods being consumed/packed
     */
    private function handleFillingStageConsumption($production, $workflow, $consumedItems)
    {
        $stockMovements = [];
        
        foreach ($consumedItems as $consumedItem) {
            // Skip items with no quantity
            if (!isset($consumedItem['consumed_quantity']) || $consumedItem['consumed_quantity'] <= 0) {
                continue;
            }
            
            $consumedQuantity = floatval($consumedItem['consumed_quantity']);
            $materialId = $consumedItem['material_id'];
            $notes = $consumedItem['notes'] ?? 'Filling stage consumption';
            // ✅ FIX: Preserve original unit from consumed_items instead of hardcoding kg
            $unit = $consumedItem['unit'] ?? 'kg'; // Get unit from consumed_item, default to kg if not provided
            
            // ✅ FIX: Parse number_of_items from notes field for accurate stock deduction
            // Notes format: "Packing: 1 items × 3 DRUM/item" or "Packing: 3 kg × 1 DRUM" or "Packing: 1 kg × 3 BAG"
            // We need to extract the number of packaging items used for stock deduction
            $numberOfItems = $consumedQuantity; // Default to consumed_quantity if parsing fails
            if ($notes && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*(?:items?|kg)\s*×\s*(\d+(?:\.\d+)?)\s*(\w+)/', $notes, $matches)) {
                // $matches[1] = first number (kg per item or items count)
                // $matches[2] = second number (number of containers)
                // $matches[3] = container type (DRUM, BAG, CONTAINER, etc.)

                // ✅ FIX: Check for all container types (DRUM, BAG, CONTAINER, TUB, PAIL, BOTTLE, CAN)
                // The second number is the container count for all these types
                if (preg_match('/(DRUM|BAG|CONTAINER|TUB|PAIL|BOTTLE|CAN|ITEM)/i', $matches[3])) {
                    $numberOfItems = floatval($matches[2]); // Second number is the container count
                } else {
                    $numberOfItems = floatval($matches[1]); // First number is the item count (fallback)
                }
            }
            
            Log::info("FILLING STAGE - Parsed item quantity from notes", [
                'material_id' => $materialId,
                'consumed_quantity_kg' => $consumedQuantity,
                'number_of_items_to_deduct' => $numberOfItems,
                'notes' => $notes
            ]);
            
            // Check if this is a filling material by looking up the product type
            $rawProduct = \App\Models\Inventory\RawProduct::find($materialId);
            $materialName = 'Unknown Material';
            $isFillingMaterial = false;
            $stockType = 'finished_good'; // default
            $inventoryType = 'finished_good'; // default
            
            if ($rawProduct) {
                $materialName = $rawProduct->title ?? 'Unknown Material';
                
                // Check if it's a filling material or packing material
                if (in_array($rawProduct->product_type, ['filling-material', 'packing-material'])) {
                    $isFillingMaterial = true;
                    $stockType = 'raw_material';
                    $inventoryType = 'raw_material';
                    
                    Log::info("FILLING STAGE - Processing filling material as raw material", [
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'product_type' => $rawProduct->product_type,
                        'consumed_quantity' => $consumedQuantity
                    ]);
                } else {
                    Log::info("FILLING STAGE - Processing as finished good", [
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'product_type' => $rawProduct->product_type,
                        'consumed_quantity' => $consumedQuantity
                    ]);
                }
            } else {
                // If not a raw product, check if it's a formulation
                $formulation = \App\Models\Manufacturing\Formulation::find($materialId);
                if ($formulation) {
                    $materialName = $formulation->formula_name ?? 'Unknown Formulation';
                }
                
                Log::info("FILLING STAGE - Processing as finished good (formulation)", [
                    'material_id' => $materialId,
                    'material_name' => $materialName,
                    'consumed_quantity' => $consumedQuantity
                ]);
            }
            
            // Create stock transaction
            // ✅ FIX: Use workflow updated_at or current time for transaction date instead of hardcoded date
            $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
            
            $transactionData = [
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stock_type' => $stockType,
                // ✅ FIX: For filling materials, deduct number of items (drums), not kg
                'quantity_change' => $isFillingMaterial ? -$numberOfItems : -$consumedQuantity,
                'transaction_date' => $transactionDate,
                // ✅ FIX: Use actual unit from consumed_item instead of hardcoding kg
                'narration' => "Production {$production->batch_number} - Filling Consumption: {$consumedQuantity} {$unit} consumed ({$notes})"
            ];
            
            // Set product_id based on material type
            if ($isFillingMaterial) {
                $transactionData['product_id'] = $materialId; // Raw product ID for filling materials
            } else {
                $transactionData['product_id'] = null; // Finished goods don't have product_id
            }
            
            $consumptionTransaction = StockTransaction::create($transactionData);
            
            // Update the appropriate stock table
            if ($isFillingMaterial) {
                // Update raw material stock in ProductStock
                $productStock = ProductStock::where('raw_product_id', $materialId)
                    ->where('stock_type', 'raw_product')
                    ->where('company_id', auth()->user()->company_id)
                    ->where('branch_id', auth()->user()->branch_id)
                    ->first();
                
                if ($productStock) {
                    // ✅ FIX: Deduct number of items (drums), not kg
                    $newQuantity = max(0, $productStock->quantity - $numberOfItems);
                    $productStock->update([
                        'quantity' => $newQuantity,
                        'updated_at' => now()
                    ]);
                    
                    Log::info("Filling material stock updated", [
                        'material_id' => $materialId,
                        'old_quantity' => $productStock->quantity,
                        'items_deducted' => $numberOfItems,
                        'consumed_quantity_kg' => $consumedQuantity,
                        'new_quantity' => $newQuantity
                    ]);
                } else {
                    Log::warning("No raw material stock found for filling material", [
                        'material_id' => $materialId,
                        'material_name' => $materialName
                    ]);
                }
            } else {
                // Update finished goods stock
                $productStock = ProductStock::where('production_id', $production->id)
                    ->where('stock_type', 'finish_goods')
                    ->first();
                
                if ($productStock) {
                    // Ensure we don't go below zero
                    $newQuantity = max(0, $productStock->quantity - $consumedQuantity);
                    $productStock->update([
                        'quantity' => $newQuantity,
                        'updated_at' => now()
                    ]);
                    
                    Log::info("Finished goods stock updated", [
                        'production_id' => $production->id,
                        'old_quantity' => $productStock->quantity,
                        'consumed_quantity' => $consumedQuantity,
                        'new_quantity' => $newQuantity
                    ]);
                }
            }
            
            // Add to stock movements for frontend
            // ✅ FIX: Show number of items for filling materials, kg for finished goods
            $displayQuantity = $isFillingMaterial ? $numberOfItems : $consumedQuantity;
            $stockMovements[] = [
                'product_name' => $materialName,
                'quantity_change' => "-{$displayQuantity} {$unit}",
                'inventory_type' => $inventoryType,
                'batch_number' => $isFillingMaterial ? 'N/A' : ($production->batch_number ?? 'N/A'),
                'transaction_id' => $consumptionTransaction->id,
                'notes' => $notes
            ];
        }
        
        return ['stock_movements' => $stockMovements];
    }

    /**
     * Create finished good record for products that don't exist in raw_products table
     */
    private function createFinishedGoodRecord($production, $finishedGood, $quantity)
    {
        try {
            // Calculate unit price based on actual production costs
            $totalCost = ProductionStageConsumption::where('production_id', $production->id)
                ->where('is_consumed', true)
                ->get()
                ->sum(function ($consumption) {
                    $material = $consumption->consumable ?? $consumption->material;
                    if ($material) {
                        $pricePerKg = getValuatedUnitPrice($material->id, 'opening_price');
                        return $consumption->quantity * $pricePerKg;
                    }
                    return 0;
                });
            
            // Calculate unit price (avoid division by zero)
            $unitPrice = $quantity > 0 ? ($totalCost / $quantity) : 0;
            
            // Create finished good record in a separate table or use existing structure
            // For now, we'll log the creation and could store in a finished_goods_inventory table
            
            $finishedGoodData = [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'product_name' => $finishedGood->formula_name ?? $finishedGood->title ?? 'Unknown Product',
                'product_id' => $finishedGood->id,
                'product_type' => $finishedGood instanceof ProductAssembly ? 'product_assembly' : 'formulation',
                'quantity' => $quantity,
                'unit_price' => round($unitPrice, 2),
                'total_value' => round($totalCost, 2),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            
            // Log the finished good creation
            Log::info("Finished Good Created", $finishedGoodData);
            
            // TODO: Store in finished_goods_inventory table if it exists
            // FinishedGoodsInventory::create($finishedGoodData);
            
            return $finishedGoodData;
            
        } catch (\Exception $e) {
            Log::error("Failed to create finished good record for production {$production->id}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Create or get RawProduct for finished goods to satisfy foreign key constraint
     */
    private function createOrGetFinishedGoodRawProduct($production, $finishedGood)
    {
        try {
            // Check if a RawProduct already exists for this finished good by title/code
            $existingRawProduct = RawProduct::where('title', $finishedGood->formula_name ?? $finishedGood->title ?? 'Finished Good')
                ->orWhere('item_code', 'FG-' . $finishedGood->id . '-' . $production->batch_number)
                ->first();
            
            if ($existingRawProduct) {
                return $existingRawProduct;
            }
            
            // Create a new RawProduct entry for the finished good
            $rawProductData = [
                'title' => $finishedGood->formula_name ?? $finishedGood->title ?? 'Finished Good',
                'item_code' => 'FG-' . $finishedGood->id . '-' . $production->batch_number,
                'unit_cost' => 0, // Will be calculated later
                'company_id' => $production->company_id ?? 1,
                'branch_id' => $production->branch_id ?? 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            
            $rawProduct = RawProduct::create($rawProductData);
            
            Log::info("Created RawProduct for finished good", [
                'raw_product_id' => $rawProduct->id,
                'finished_good_id' => $finishedGood->id,
                'finished_good_type' => $finishedGood instanceof ProductAssembly ? 'ProductAssembly' : 'Formulation',
                'production_id' => $production->id
            ]);
            
            return $rawProduct;
            
        } catch (\Exception $e) {
            Log::error("Failed to create RawProduct for finished good {$finishedGood->id}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Create stock transactions for final stage
     */
    private function createFinalStageTransactions($production, $workflow, $consumedItems)
    {
        $currentStage = $production->currentStage;
        $stockMovements = [];
        $accountTransactions = [];

        // Get accounting accounts
        $finishedGoodsAccount = $this->getAccountByConfig('finish_goods_account_id', 'manufacturing');
        $producedGoodsAccount = $this->getAccountByConfig('produced_goods_account_id', 'manufacturing');
        $rawMaterialAccount = $this->getAccountByConfig('raw_material_stock_accounting_id', 'inventory');

        // Get current stage consumed materials
        $currentConsumed = 0;
        foreach ($consumedItems as $item) {
            $currentConsumed += $item['consumed_quantity'];
        }

        $rawMaterialValue = 0;
        $finishedGoodsValue = 0;

        // Get total Produced Good stock for this production
        $totalProducedGoods = StockTransaction::where('production_id', $production->id)
            ->where('stock_type', 'produced_good')
            ->sum('quantity_change');

        // Get unique materials for current stage
        $currentMaterials = [];
        foreach ($consumedItems as $item) {
            $currentMaterials[] = $item['material_id'];
        }
        $currentMaterials = array_unique($currentMaterials);

        // Skip if no materials to process
        if (empty($currentMaterials)) {
            return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
        }

        foreach ($currentMaterials as $materialId) {
            $material = RawProduct::find($materialId);
            if (!$material) continue;

            // Calculate costs for accounting
            $unitCost = $material->unit_cost ?? 0;
            $rawMaterialValue += $unitCost * $currentConsumed;
            $finishedGoodsValue += $unitCost * ($totalProducedGoods + $currentConsumed);

            // ✅ FIX: Use workflow updated_at or current time for transaction date instead of hardcoded date
            $transactionDate = $workflow->updated_at ? $workflow->updated_at->toDateString() : now()->toDateString();
            
            // Raw Material stock MINUS current stage consumption
            $rawMaterialTransaction = StockTransaction::create([
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stock_type' => 'raw_material',
                'product_id' => $material->id,
                'quantity_change' => -$currentConsumed,
                'transaction_date' => $transactionDate,
                'narration' => "Production {$production->id} - {$currentStage->name}: Final stage raw material consumption"
            ]);

            // Produced Good stock MINUS total produced goods
            $producedGoodTransaction = StockTransaction::create([
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stock_type' => 'produced_good',
                'product_id' => $material->id,
                'quantity_change' => -$totalProducedGoods,
                'transaction_date' => $transactionDate,
                'narration' => "Production {$production->id} - {$currentStage->name}: Produced goods transferred to finished goods"
            ]);

            // Finished Good stock PLUS (produced goods + current consumption)
            $finishedGoodTransaction = StockTransaction::create([
                'production_id' => $production->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stock_type' => 'finished_good',
                'product_id' => $material->id,
                'quantity_change' => $totalProducedGoods + $currentConsumed,
                'transaction_date' => $transactionDate,
                'narration' => "Production {$production->id} - {$currentStage->name}: Finished goods completed"
            ]);

            // Update product_stock table for all three
            $this->updateProductStock($material->id, 'raw_material', -$currentConsumed);
            $this->updateProductStock($material->id, 'produced_goods', -$totalProducedGoods);
            $this->updateProductStock($material->id, 'finish_goods', $totalProducedGoods + $currentConsumed);

            // Add to stock movements for frontend
            $stockMovements[] = [
                'product_name' => $material->title,
                'quantity_change' => "-{$currentConsumed} kg",
                'inventory_type' => 'raw_material',
                'batch_number' => $production->batch_number ?? 'N/A',
                'transaction_id' => $rawMaterialTransaction->id
            ];
            
            $stockMovements[] = [
                'product_name' => $material->title,
                'quantity_change' => "-{$totalProducedGoods} kg",
                'inventory_type' => 'produced_good',
                'batch_number' => $production->batch_number ?? 'N/A',
                'transaction_id' => $producedGoodTransaction->id
            ];
            
            $stockMovements[] = [
                'product_name' => $material->title,
                'quantity_change' => "+".($totalProducedGoods + $currentConsumed)." kg",
                'inventory_type' => 'finished_good',
                'batch_number' => $production->batch_number ?? 'N/A',
                'transaction_id' => $finishedGoodTransaction->id
            ];
        }

        // Create accounting entries for final stage
        if ($rawMaterialValue > 0) {
            // Entry 1: Raw material consumption (if any in final stage)
            $transactionResult = $this->createAccountingEntry($production, $producedGoodsAccount, $rawMaterialAccount, $rawMaterialValue,
                "Production {$production->id} - Stage {$currentStage->name}: Final stage raw material consumption");
            
            if ($transactionResult) {
                $accountTransactions = array_merge($accountTransactions, $transactionResult);
            }
        }

        if ($finishedGoodsValue > 0) {
            // Entry 2: Transfer produced goods to finished goods
            $transactionResult = $this->createAccountingEntry($production, $finishedGoodsAccount, $producedGoodsAccount, $finishedGoodsValue,
                "Production {$production->id} - Stage {$currentStage->name}: Finished goods completed");
            
            if ($transactionResult) {
                $accountTransactions = array_merge($accountTransactions, $transactionResult);
            }
        }

        return ['stock_movements' => $stockMovements, 'account_transactions' => $accountTransactions];
    }

    /**
     * Update product stock
     */
    private function updateProductStock($productId, $stockType, $quantityChange)
    {
        // Get current stock
        $currentStock = ProductStock::where('raw_product_id', $productId)
            ->where('stock_type', $stockType)
            ->where('company_id', auth()->user()->company_id)
            ->where('branch_id', auth()->user()->branch_id)
            ->first();

        if ($currentStock) {
            $newQuantity = $currentStock->quantity + $quantityChange;

            // Validate stock doesn't go negative
            if ($newQuantity < 0) {
                $material = RawProduct::find($productId);
                $materialName = $material ? $material->name : 'Unknown Material';
                throw new \Exception("Insufficient stock for '{$materialName}'. Current stock: {$currentStock->quantity}, Required: {$quantityChange}");
            }

            $currentStock->update([
                'quantity' => $newQuantity,
                'stock_status' => $newQuantity > 0 ? 'in_stock' : 'out_of_stock'
            ]);
        }
    }

    /**
     * Get account by configuration
     */
    private function getAccountByConfig($configName, $category)
    {
        $config = AccountingConfiguration::where('accounting_category', $category)
            ->where('name', $configName)
            ->first();

        return $config ? $config->account : null;
    }

    /**
     * Create accounting entry
     */
    private function createAccountingEntry($production, $debitAccount, $creditAccount, $amount, $narration)
    {
        // Debug logging
        Log::info("createAccountingEntry called", [
            'production_id' => $production->id,
            'debit_account' => $debitAccount ? $debitAccount->name : 'NULL',
            'credit_account' => $creditAccount ? $creditAccount->name : 'NULL',
            'amount' => $amount,
            'narration' => $narration
        ]);

        if (!$debitAccount || !$creditAccount) {
            Log::warning("Skipping accounting entry - missing accounts", [
                'production_id' => $production->id,
                'has_debit_account' => $debitAccount ? true : false,
                'has_credit_account' => $creditAccount ? true : false
            ]);
            return []; // Skip if accounts are not configured
        }

        // Validate that debit and credit amounts balance
        if ($amount <= 0) {
            Log::error("Accounting entry amount must be greater than zero", [
                'production_id' => $production->id,
                'amount' => $amount
            ]);
            throw new \Exception('Accounting entry amount must be greater than zero');
        }

        Log::info("Creating accounting transactions using doAccountTransaction", [
            'production_id' => $production->id,
            'debit_account_id' => $debitAccount->id,
            'credit_account_id' => $creditAccount->id,
            'amount' => $amount
        ]);

        // Generate transaction code for tracking
        $transactionCode = generateCode('account_transaction')['account_transaction'];

        // Create debit entry - Inventory Account Increases (Asset)
        $this->doAccountTransaction(
            $debitAccount->id,
            'debit',
            $narration,
            $amount,
            'production',
            Production::class,
            $production->id,
            $transactionCode
        );

        // Create credit entry - Inventory Account Decreases (Asset)
        $this->doAccountTransaction(
            $creditAccount->id,
            'credit',
            $narration,
            $amount,
            'production',
            Production::class,
            $production->id,
            $transactionCode
        );

        Log::info("Accounting transactions created successfully using doAccountTransaction", [
            'production_id' => $production->id,
            'transaction_code' => $transactionCode
        ]);

        // Return formatted inventory account movements for frontend
        return [
            [
                'account_name' => $debitAccount->name,
                'account_type' => 'debit',
                'amount' => $amount,
                'description' => $narration,
                'transaction_code' => $transactionCode,
                'account_id' => $debitAccount->id,
                'movement_type' => 'inventory_increase', // Debit = Asset Increase
                'inventory_effect' => 'INCREASE', // Clear indication for frontend
                'calculation_breakdown' => [
                    'unit_price' => $this->getUnitPriceForProduction($production),
                    'quantity' => $this->getTotalQuantityForProduction($production),
                    'formula' => 'Unit Price × Quantity = Amount',
                    'calculated_amount' => $amount
                ]
            ],
            [
                'account_name' => $creditAccount->name,
                'account_type' => 'credit',
                'amount' => $amount,
                'description' => $narration,
                'transaction_code' => $transactionCode,
                'account_id' => $creditAccount->id,
                'movement_type' => 'inventory_decrease', // Credit = Asset Decrease
                'inventory_effect' => 'DECREASE', // Clear indication for frontend
                'calculation_breakdown' => [
                    'unit_price' => $this->getUnitPriceForProduction($production),
                    'quantity' => $this->getTotalQuantityForProduction($production),
                    'formula' => 'Unit Price × Quantity = Amount',
                    'calculated_amount' => $amount
                ]
            ]
        ];
    }

    /**
     * Get unit price for production calculation
     */
    private function getUnitPriceForProduction($production)
    {
        // Get the first consumed material for this production
        $consumedMaterial = ItemConsumed::where('production_id', $production->id)
            ->first();

        if ($consumedMaterial) {
            $material = RawProduct::find($consumedMaterial->material_id);
            if ($material) {
                return getValuatedUnitPrice($material->id, 'opening_price');
            }
        }

        return 0;
    }

    /**
     * Get total quantity for production calculation
     */
    private function getTotalQuantityForProduction($production)
    {
        // Get the total consumed quantity for this production
        $totalQuantity = ItemConsumed::where('production_id', $production->id)
            ->sum('consumed_quantity');

        return $totalQuantity;
    }

    /**
     * Get stock transactions for a production
     */
    public function getStockTransactions(Production $production)
    {
        return $this->doDBTransaction(function () use ($production) {
            $stockTransactions = $production->stockTransactions()
                ->with(['stage', 'product'])
                ->orderBy('transaction_date')
                ->orderBy('created_at')
                ->get()
                ->map(function ($transaction) use ($production) {
                    // ✅ FIX: For finished_good and produced_good transactions with NULL product_id, show the formulation/product assembly
                    $productInfo = null;
                    if ($transaction->product) {
                        // Raw material or packaging material
                        $productInfo = [
                            'id' => $transaction->product->id,
                            'name' => $transaction->product->name ?? $transaction->product->title,
                            'title' => $transaction->product->title,
                        ];
                    } elseif ($transaction->stock_type === 'finished_good' || $transaction->stock_type === 'produced_good') {
                        // Finished good or produced good from formulation/product assembly
                        $finishedGood = $production->productAssembly ?? $production->formulation;
                        if ($finishedGood) {
                            $productName = $finishedGood->formula_name ?? $finishedGood->title ?? ($transaction->stock_type === 'produced_good' ? 'Produced Goods' : 'Finished Good');
                            $productInfo = [
                                'id' => $finishedGood->id,
                                'name' => $productName,
                                'title' => $productName,
                            ];
                        } else {
                            // Fallback if no formulation/product assembly found
                            $productInfo = [
                                'id' => null,
                                'name' => $transaction->stock_type === 'produced_good' ? 'Produced Goods' : 'Finished Good',
                                'title' => $transaction->stock_type === 'produced_good' ? 'Produced Goods' : 'Finished Good',
                            ];
                        }
                    }
                    
                    return [
                        'id' => $transaction->id,
                        'production_id' => $transaction->production_id,
                        'stage' => [
                            'id' => $transaction->stage->id,
                            'name' => $transaction->stage->name,
                            'is_produced_good_stage' => $transaction->stage->is_produced_good_stage,
                            'is_final_stage' => $transaction->stage->is_final_stage,
                        ],
                        'stock_type' => $transaction->stock_type,
                        'product' => $productInfo,
                        'quantity_change' => $transaction->quantity_change,
                        'transaction_date' => $transaction->transaction_date,
                        'narration' => $transaction->narration,
                        'created_at' => $transaction->created_at,
                        'updated_at' => $transaction->updated_at,
                    ];
                });

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'total_transactions' => $stockTransactions->count(),
                'stock_movements' => $stockTransactions,
                'summary' => [
                    'total_raw_material_consumed' => $production->stockTransactions()
                        ->where('stock_type', 'raw_material')
                        ->where('quantity_change', '<', 0)
                        ->sum('quantity_change') * -1,
                    'total_produced_goods_created' => $production->stockTransactions()
                        ->where('stock_type', 'produced_good')
                        ->where('quantity_change', '>', 0)
                        ->sum('quantity_change'),
                    'total_finished_goods_created' => $production->stockTransactions()
                        ->where('stock_type', 'finished_good')
                        ->where('quantity_change', '>', 0)
                        ->sum('quantity_change'),
                ]
            ];
        }, 'Stock transactions retrieved successfully', 'Failed to retrieve stock transactions');
    }

    /**
     * Initiate production with stage-wise consumption planning
     */
    public function initiateWithConsumption(Request $request)
    {
        // First, filter out consumed_items from stages where is_consuming_items is false
        $filteredStageConsumptions = collect($request->stage_consumptions)->map(function ($stage) {
            $isConsuming = $stage['is_consuming_items'] ?? true;
            if (!$isConsuming) {
                $stage['consumed_items'] = []; // Clear consumed_items if not consuming
            }
            return $stage;
        })->toArray();

        // Temporarily replace the stage_consumptions for validation
        $request->merge(['stage_consumptions' => $filteredStageConsumptions]);

        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version_id' => 'nullable|exists:formulation_versions,id',
            'batch_size' => 'required|numeric|min:0.000001',
            'pipeline_id' => 'required|exists:pipelines,id',
            'priority' => 'required|in:low,medium,high',
            'initiated_by' => 'required|exists:users,id',
            'scheduled_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'stage_consumptions' => 'required|array|min:1',
            'stage_consumptions.*.stage_id' => 'required|exists:pipeline_stages,id',
            'stage_consumptions.*.stage_name' => 'required|string',
            'stage_consumptions.*.stage_order' => 'nullable|integer|min:0',
            'stage_consumptions.*.is_consuming_items' => 'nullable|boolean',
            'stage_consumptions.*.consumed_items' => 'nullable|array',
            'stage_consumptions.*.consumed_items.*.material_id' => 'required|integer',
            'stage_consumptions.*.consumed_items.*.material_name' => 'nullable|string',
            'stage_consumptions.*.consumed_items.*.quantity' => 'required|numeric|min:0.000001',
            'stage_consumptions.*.consumed_items.*.unit' => 'required|string',
            'stage_consumptions.*.consumed_items.*.is_formula_item' => 'nullable|boolean',
            'stage_consumptions.*.consumed_items.*.consumed_from_type' => 'nullable|string|in:raw_material,finished_good',
            'stage_consumptions.*.consumed_items.*.finished_good_batch_id' => 'nullable|integer|exists:productions,id',
            'stage_consumptions.*.consumed_items.*.finished_good_batch_number' => 'nullable|string|max:50',
        ]);

        // Custom validation: validate material IDs exist if consumed_items are provided
foreach ($request->stage_consumptions as $index => $stageConsumption) {
    $consumedItems = $stageConsumption['consumed_items'] ?? [];
    
    // Validate material IDs exist (with proper scope handling) if there are consumed items
    if (!empty($consumedItems)) {
        foreach ($consumedItems as $itemIndex => $item) {
            $materialId = $item['material_id'] ?? null;
            if ($materialId) {
                $isFormulaItem = $item['is_formula_item'] ?? true;
                
                // Try to find as raw material first
                $rawMaterial = RawProduct::withoutGlobalScopes()->find($materialId);
                
                // If not found, try to find as formula/finished good
                $finishedGood = null;
                if (!$rawMaterial) {
                    $finishedGood = Formulation::withoutGlobalScopes()->find($materialId);
                }
                
                // If neither exists, return error
                if (!$rawMaterial && !$finishedGood) {
                    return response()->json([
                        'success' => false,
                        'message' => "Material/Formula ID {$materialId} ('{$item['material_name']}') does not exist in the system.",
                        'errors' => [
                            "stage_consumptions.{$index}.consumed_items.{$itemIndex}.material_id" => [
                                "The selected material or finished good is invalid."
                            ]
                        ]
                    ], 422);
                }
            }
        }
    }
}

        return $this->doDBTransaction(function () use ($request) {
            // Get formula and version
            $formula = Formulation::findOrFail($request->formula_id);
            
            // If no version specified, use the current version
            $versionId = $request->version_id;
            if (!$versionId) {
                $versionId = $formula->current_version_id;
                if (!$versionId) {
                    // Get the latest version
                    $latestVersion = FormulationVersion::where('formulation_id', $formula->id)
                        ->orderBy('version_number', 'desc')
                        ->first();
                    if (!$latestVersion) {
                        throw new \Exception('No version found for this formula. Please create a version first.');
                    }
                    $versionId = $latestVersion->id;
                }
            }

            // Validate version belongs to formula
            $version = FormulationVersion::where('id', $versionId)
                ->where('formulation_id', $formula->id)
                ->firstOrFail();

            // Validate pipeline exists
            $pipeline = Pipeline::findOrFail($request->pipeline_id);

            // Validate initiated_by employee exists
            $employee = User::findOrFail($request->initiated_by);

            // Calculate total consumption across all stages
            $totalConsumption = 0;
            foreach ($request->stage_consumptions as $stageConsumption) {
                foreach ($stageConsumption['consumed_items'] as $item) {
                    $totalConsumption += $item['quantity'];
                }
            }

            // Validate total consumption doesn't exceed batch size
            // Allow some tolerance (e.g., 1% more for wastage)
            $tolerance = $request->batch_size * 0.01;
            if ($totalConsumption > ($request->batch_size + $tolerance)) {
                throw new \Exception("Total consumption ({$totalConsumption} kg) exceeds batch size ({$request->batch_size} kg). Please adjust the quantities.");
            }

            // Get the first stage of the selected pipeline
            $firstStage = PipelineStage::where('pipeline_id', $request->pipeline_id)
                ->orderBy('order')
                ->first();

            if (!$firstStage) {
                throw new \Exception('The selected pipeline has no stages. Please add stages to the pipeline first.');
            }

            // Generate unique batch number
            $batchNumber = 'BATCH-' . date('Ymd') . '-' . str_pad(
                Production::whereDate('created_at', today())->count() + 1,
                4,
                '0',
                STR_PAD_LEFT
            );

            // Create production record
            $production = new Production();
            $production->batch_number = $batchNumber;
            $production->no_of_quantity = $request->batch_size;
            $production->batch_size = $request->batch_size; // ✅ Fix: Set batch_size for remaining calculations
            $production->formula_id = $request->formula_id;
            $production->version_id = $versionId;
            $production->pipeline_id = $request->pipeline_id;
            $production->current_stage_id = $firstStage->id;
            $production->status = StatusEnum::Pending->value;
            $production->priority = $request->priority;
            $production->scheduled_date = $request->scheduled_date;
            $production->initiated_by = $request->initiated_by;
            $production->notes = $request->notes;
            $production->generation_type = 'manual';
            $production->is_active = true;
            $production->save();

            // Create production quantity details
            $production->productionQuantityDetails()->create([
                'total_quantity' => $production->no_of_quantity,
                'remaining_quantity' => $production->no_of_quantity,
                'used_quantity' => 0,
            ]);

            // Save stage consumption plans
            foreach ($request->stage_consumptions as $stageConsumption) {
                $consumedItems = $stageConsumption['consumed_items'] ?? [];
                
                // Skip stages that have no consumed items (regardless of is_consuming_items flag)
                if (empty($consumedItems)) {
                    continue;
                }
                
                foreach ($consumedItems as $item) {
                    $materialId = $item['material_id'];
                    $consumedFromType = $item['consumed_from_type'] ?? 'raw_material';
                    
                    // Determine consumable_type based on consumed_from_type
                    $consumableType = null;
                    $consumableId = null;
                    
                    if ($consumedFromType === 'finished_good' || $consumedFromType === 'formulation') {
                        // It's a formulation/finished good
                        $consumableType = Formulation::class;
                        $consumableId = $materialId;
                    } else {
                        // It's a raw material - verify it exists
                        $rawMaterial = RawProduct::withoutGlobalScopes()->find($materialId);
                        if ($rawMaterial) {
                            $consumableType = RawProduct::class;
                            $consumableId = $materialId;
                        } else {
                            // Try to find it as a formulation
                            $formulation = Formulation::find($materialId);
                            if ($formulation) {
                                $consumableType = Formulation::class;
                                $consumableId = $materialId;
                            }
                        }
                    }
                    
                    ProductionStageConsumption::create([
                        'production_id' => $production->id,
                        'stage_id' => $stageConsumption['stage_id'],
                        'pipeline_id' => $request->pipeline_id,
                        'material_id' => $consumableType === RawProduct::class ? $materialId : null,
                        'consumable_id' => $consumableId,
                        'consumable_type' => $consumableType,
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'is_formula_item' => $item['is_formula_item'] ?? true,
                        'is_consumed' => false,
                        'consumed_at' => null,
                        'consumed_from_type' => $consumedFromType,
                        'finished_good_batch_id' => $item['finished_good_batch_id'] ?? null,
                        'finished_good_batch_number' => $item['finished_good_batch_number'] ?? null,
                    ]);
                }
            }

            // NEW: Process stock deduction and create stock transactions using existing system
            $stockTransactionsCreated = [];
            $accountTransactionsCreated = [];
            $reservesCreated = [];
            $totalMaterialCost = 0;
            $totalQuantityDeducted = 0;
            $materialsCount = 0;

            foreach ($request->stage_consumptions as $stageConsumption) {
                $consumedItems = $stageConsumption['consumed_items'] ?? [];
                
                foreach ($consumedItems as $item) {
                    $materialId = $item['material_id'];
                    $quantity = $item['quantity'];
                    $materialName = $item['material_name'] ?? 'Unknown';
                    $unit = $item['unit'] ?? 'kg';
                    $isFormulaItem = $item['is_formula_item'] ?? true;
                    
                    // Get material cost and current stock
                    $materialCost = 0;
                    $currentStock = 0;
                    $material = RawProduct::withoutGlobalScopes()->find($materialId);
                    if ($material) {
                        // ✅ FIX: Use getValuatedUnitPrice() for accurate cost calculation based on valuation method
                        $materialCost = getValuatedUnitPrice($materialId, 'opening_price') ?? 0;
                        $currentStock = ProductStock::where('raw_product_id', $materialId)
                            ->where('company_id', auth()->user()->company_id ?? null)
                            ->where('branch_id', auth()->user()->branch_id ?? null)
                            ->sum('quantity');
                    }
                    
                    $totalCost = $materialCost * $quantity;
                    $remainingStock = $currentStock - $quantity;
                    
                    // ✅ NEW: Create ProductionReserve entry for tracking reserved materials
                    // Status is RESERVED initially - will be marked as CONSUMED when produced goods stage completes
                    if ($material) {
                        $reserve = ProductionReserve::create([
                            'company_id' => auth()->user()->company_id ?? null,
                            'branch_id' => auth()->user()->branch_id ?? null,
                            'production_id' => $production->id,
                            'formula_id' => $request->formula_id,
                            'formula_version_id' => $versionId,
                            'pipeline_stage_id' => $stageConsumption['stage_id'],
                            'raw_product_id' => $materialId,
                            'reserved_quantity' => $quantity,
                            'reserved_unit' => $unit,
                            'consumed_quantity' => 0, // Will be updated when produced goods stage completes
                            'status' => ProductionReserve::STATUS_RESERVED, // Reserved, not consumed yet
                            'reserved_at' => now(),
                            'consumed_at' => null, // Will be set when consumed
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                        
                        $reservesCreated[] = [
                            'id' => $reserve->id,
                            'material_id' => $materialId,
                            'material_name' => $materialName,
                            'reserved_quantity' => $quantity,
                            'unit' => $unit,
                            'status' => $reserve->status,
                        ];
                        
                        Log::info("ProductionReserve created", [
                            'reserve_id' => $reserve->id,
                            'production_id' => $production->id,
                            'material_id' => $materialId,
                            'material_name' => $materialName,
                            'reserved_quantity' => $quantity,
                        ]);
                    }
                    
                    // Create stock transaction using existing StockTransaction model
                    $stockTransaction = StockTransaction::create([
                        'production_id' => $production->id,
                        'stage_id' => $stageConsumption['stage_id'],
                        'stock_type' => 'raw_material',
                        'product_id' => $isFormulaItem ? $materialId : null,
                        'quantity_change' => -$quantity, // Negative for consumption
                        'transaction_date' => now()->toDateString(),
                        'narration' => "Material consumption for production batch {$batchNumber}: {$materialName} ({$quantity} {$unit})",
                    ]);
                    
                    // ✅ FIX: Create ItemConsumed record for cost calculation
                    // Get or create workflow for this stage
                    $workflow = Workflow::firstOrCreate(
                        [
                            'source_id' => $production->id,
                            'source_type' => Production::class,
                            'pipeline_stage_id' => $stageConsumption['stage_id'],
                        ],
                        [
                            'status' => 'pending', // ✅ FIXED: Use 'pending' for production initiation
                            'assigned_to_id' => $request->initiated_by,
                            'percentage_progress' => 0,
                            'is_quality_checked_completed' => false,
                            'operator_note' => 'Material consumed during production initiation',
                        ]
                    );
                    
                    ItemConsumed::create([
                        'production_id' => $production->id,
                        'workflow_id' => $workflow->id,
                        'material_id' => $materialId,
                        'stage_id' => $stageConsumption['stage_id'],
                        'consumed_by' => $request->initiated_by,
                        'consumed_quantity' => $quantity,
                        'unit' => $unit,
                        'is_formula_item' => $isFormulaItem,
                        'consumed_at' => now(),
                        'notes' => 'Consumed during production initiation',
                    ]);
                    
                    Log::info("ItemConsumed created during production initiation", [
                        'production_id' => $production->id,
                        'workflow_id' => $workflow->id,
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'consumed_quantity' => $quantity,
                        'stage_id' => $stageConsumption['stage_id']
                    ]);
                    
                    $stockTransactionsCreated[] = [
                        'id' => $stockTransaction->id,
                        'material_id' => $materialId,
                        'material_name' => $materialName,
                        'quantity_consumed' => $quantity,
                        'unit' => $unit,
                        'remaining_stock' => round($remainingStock, 2),
                        'transaction_date' => $stockTransaction->transaction_date,
                    ];
                    
                    // REMOVED: COGS and Inventory accounting transactions during production
                    // Raw material COGS should only be recorded when goods are SOLD, not during production
                    // The stock transaction and ItemConsumed records above already track the material consumption
                    // Accounting entry for COGS will be created during sale invoice processing
                    /*
                    // Create account transactions for inventory accounting (double-entry)
                    // Debit: Work-in-Progress / COGS (increase expense/asset)
                    // Credit: Inventory-Items (decrease inventory asset)
                    if ($totalCost > 0) {
                        // Get Inventory-Items account (to credit - reduce inventory)
                        $inventoryAccount = $this->getInventoryItemsAccount();
                        
                        // Get COGS/WIP account (to debit - increase expense)
                        $cogsAccount = $this->getCOGSAccount();
                        
                        // Create Credit entry for Inventory-Items (reducing inventory)
                        if ($inventoryAccount) {
                            $creditTransactionCode = generateCode('account_transaction')['account_transaction'];
                            \App\Models\Finance\AccountTransaction::create([
                                'company_id' => auth()->user()->company_id,
                                'branch_id' => auth()->user()->branch_id,
                                'account_id' => $inventoryAccount->id,
                                'type' => 'credit',
                                'amount' => $totalCost,
                                'transaction_through' => 'production',
                                'source_type' => Production::class,
                                'source_id' => $production->id,
                                'transaction_code' => $creditTransactionCode,
                                'description' => "Inventory reduction for production batch {$batchNumber}: {$materialName} ({$quantity} {$unit})",
                                'created_by' => auth()->id(),
                                'updated_by' => auth()->id(),
                            ]);
                            
                            $accountTransactionsCreated[] = [
                                'transaction_id' => $creditTransactionCode,
                                'account_name' => $inventoryAccount->name,
                                'type' => 'credit',
                                'material_name' => $materialName,
                                'amount' => round($totalCost, 2),
                                'description' => "Inventory reduction for {$materialName}",
                            ];
                        }
                        
                        // Create Debit entry for COGS/WIP (increasing expense)
                        if ($cogsAccount) {
                            $debitTransactionCode = generateCode('account_transaction')['account_transaction'];
                            \App\Models\Finance\AccountTransaction::create([
                                'company_id' => auth()->user()->company_id,
                                'branch_id' => auth()->user()->branch_id,
                                'account_id' => $cogsAccount->id,
                                'type' => 'debit',
                                'amount' => $totalCost,
                                'transaction_through' => 'production',
                                'source_type' => Production::class,
                                'source_id' => $production->id,
                                'transaction_code' => $debitTransactionCode,
                                'description' => "Material cost for production batch {$batchNumber}: {$materialName} ({$quantity} {$unit})",
                                'created_by' => auth()->id(),
                                'updated_by' => auth()->id(),
                            ]);
                            
                            $accountTransactionsCreated[] = [
                                'transaction_id' => $debitTransactionCode,
                                'account_name' => $cogsAccount->name,
                                'type' => 'debit',
                                'material_name' => $materialName,
                                'amount' => round($totalCost, 2),
                                'description' => "Material cost for {$materialName}",
                            ];
                        }
                        
                        if (!$inventoryAccount && !$cogsAccount) {
                            Log::warning('Neither Inventory nor COGS account found for material cost recording', [
                                'material_id' => $materialId,
                                'material_name' => $materialName,
                                'total_cost' => $totalCost
                            ]);
                        }
                    } else {
                        Log::info("Skipping account transaction for {$materialName} - cost is {$totalCost}");
                    }
                    */
                    
                    $totalMaterialCost += $totalCost;
                    $totalQuantityDeducted += $quantity;
                    $materialsCount++;

                    // Deduct stock from ProductStock for any raw material
                    if ($material) {
                        ProductStock::where('raw_product_id', $materialId)
                            ->where('company_id', auth()->user()->company_id ?? null)
                            ->where('branch_id', auth()->user()->branch_id ?? null)
                            ->decrement('quantity', $quantity);
                    }
                }
            }

            // ===== Update Production Record to Mark Stock Reserved =====
            if (!empty($reservesCreated)) {
                $production->is_stock_reserved = true;
                $production->stock_reserved_at = now();
                $production->save();

                Log::info("Production stock reservation marked", [
                    'production_id' => $production->id,
                    'batch_number' => $production->batch_number,
                    'reserves_count' => count($reservesCreated),
                    'is_stock_reserved' => true,
                    'stock_reserved_at' => $production->stock_reserved_at,
                ]);
            }

            // Load relationships for response
            $production->load([
                'formulation',
                'formulationVersion',
                'pipeline',
                'currentStage',
                'stageConsumptions.consumable',
                'stageConsumptions.stage'
            ]);

            return [
                'production' => $production,
                'batch_number' => $batchNumber,
                'total_consumption_planned' => $totalConsumption,
                'stage_count' => count($request->stage_consumptions),
                
                // NEW: Stock movement and accounting summary using existing systems
                'stock_movements_created' => $stockTransactionsCreated,
                'account_transactions_created' => $accountTransactionsCreated,
                'reserves_created' => $reservesCreated,
                'total_material_cost' => round($totalMaterialCost, 2),
                'materials_consumed' => $materialsCount,
            ];
        }, 'Production initiated successfully with stage consumption planning', 'Failed to initiate production');
    }

    /**
     * Get COGS account for material costs
     */
    private function getCOGSAccount()
    {
        // ✅ FIX: Use proper accounting configuration instead of random fallback
        // Try to get from accounting configuration first
        $config = AccountingConfiguration::where('accounting_category', 'manufacturing')
            ->where('name', 'raw_material_cogs_account_id')
            ->first();
            
        if ($config && $config->account) {
            return $config->account;
        }
        
        // Fallback: Try to find Raw Material-CGS account
        $cogsAccount = \App\Models\Finance\Account::withoutGlobalScopes()
            ->where('name', 'Raw Material-CGS')
            ->orWhere('code', '521100')
            ->first();
            
        if ($cogsAccount) {
            return $cogsAccount;
        }
        
        // Try to find generic COGS account
        $cogsAccount = \App\Models\Finance\Account::withoutGlobalScopes()
            ->where('name', 'Cost of Goods Sold')
            ->orWhere('code', '5001')
            ->first();
            
        if ($cogsAccount) {
            return $cogsAccount;
        }
        
        // ❌ REMOVED: Do NOT use random first account as fallback!
        // If no COGS account found, log warning and return null
        // This will prevent incorrect accounting entries
        Log::warning('COGS account not configured for production material costs', [
            'suggestion' => 'Configure raw_material_cogs_account_id in accounting_configurations table'
        ]);
        
        return null;
    }

    /**
     * Get Inventory-Items account for inventory reduction
     */
    private function getInventoryItemsAccount()
    {
        // Try to get from accounting configuration first
        $config = AccountingConfiguration::where('accounting_category', 'inventory')
            ->where('name', 'inventory_items_account_id')
            ->first();
            
        if ($config && $config->account) {
            return $config->account;
        }
        
        // Fallback: Try to find Inventory-Items account by name
        $inventoryAccount = \App\Models\Finance\Account::withoutGlobalScopes()
            ->where('name', 'LIKE', '%Inventory%Items%')
            ->orWhere('name', 'LIKE', '%Raw Material%Inventory%')
            ->first();
            
        if ($inventoryAccount) {
            return $inventoryAccount;
        }
        
        // Try to find by common account codes
        $inventoryAccount = \App\Models\Finance\Account::withoutGlobalScopes()
            ->where('code', '1400') // Common inventory account code
            ->orWhere('code', '1410')
            ->orWhere('code', '140100')
            ->first();
            
        if ($inventoryAccount) {
            return $inventoryAccount;
        }
        
        // Try to find any inventory-related account
        $inventoryAccount = \App\Models\Finance\Account::withoutGlobalScopes()
            ->where('name', 'LIKE', '%Inventory%')
            ->where('account_type', 'asset')
            ->first();
            
        if ($inventoryAccount) {
            return $inventoryAccount;
        }
        
        Log::warning('Inventory-Items account not configured for production material costs', [
            'suggestion' => 'Configure inventory_items_account_id in accounting_configurations table'
        ]);
        
        return null;
    }

    /**
     * Get stage consumption for a specific production and stage
     */
    public function getStageConsumption($productionId, $stageId)
    {
        return $this->doDBTransaction(function () use ($productionId, $stageId) {
            $production = Production::findOrFail($productionId);
            $stage = PipelineStage::findOrFail($stageId);

            // Get consumption records for this production and stage
            $consumptions = ProductionStageConsumption::where('production_id', $productionId)
                ->where('stage_id', $stageId)
                ->with(['consumable', 'stage'])
                ->get();

            $consumedItems = $consumptions->map(function ($consumption) {
                // Determine material details from either material_id or polymorphic consumable
                $materialId = null;
                $materialName = 'Unknown';
                $materialCode = null;
                $consumableType = null;
                
                if ($consumption->consumable_id && $consumption->consumable_type) {
                    // Using new polymorphic relationship
                    $consumable = $consumption->consumable;
                    
                    if ($consumable) {
                        if ($consumable instanceof RawProduct) {
                            $materialId = $consumable->id;
                            $materialName = $consumable->title;
                            $materialCode = $consumable->item_code;
                            $consumableType = 'raw_material';
                        } elseif ($consumable instanceof Formulation) {
                            $materialId = $consumable->id;
                            $materialName = $consumable->formula_name;
                            $materialCode = $consumable->formula_code;
                            $consumableType = 'formulation';
                        }
                    } else {
                        // Polymorphic relationship returned null - consumable_type might be wrong
                        // Try to find by ID in both tables
                        $rawProduct = RawProduct::withoutGlobalScopes()->find($consumption->consumable_id);
                        if ($rawProduct) {
                            $materialId = $rawProduct->id;
                            $materialName = $rawProduct->title;
                            $materialCode = $rawProduct->item_code;
                            $consumableType = 'raw_material';
                        } else {
                            $formulation = Formulation::withoutGlobalScopes()->find($consumption->consumable_id);
                            if ($formulation) {
                                $materialId = $formulation->id;
                                $materialName = $formulation->formula_name ?? $formulation->name;
                                $materialCode = $formulation->formula_code;
                                $consumableType = 'formulation';
                            }
                        }
                    }
                } elseif ($consumption->consumable_id && !$consumption->consumable_type) {
                    // consumable_id exists but type is null - try to determine type
                    $rawProduct = RawProduct::withoutGlobalScopes()->find($consumption->consumable_id);
                    if ($rawProduct) {
                        $materialId = $rawProduct->id;
                        $materialName = $rawProduct->title;
                        $materialCode = $rawProduct->item_code;
                        $consumableType = 'raw_material';
                    } else {
                        // Check if it's a formulation
                        $formulation = Formulation::withoutGlobalScopes()->find($consumption->consumable_id);
                        if ($formulation) {
                            $materialId = $formulation->id;
                            $materialName = $formulation->formula_name ?? $formulation->name;
                            $materialCode = $formulation->formula_code;
                            $consumableType = 'formulation';
                        }
                    }
                } elseif ($consumption->material_id) {
                    // Fallback to old material_id relationship
                    $material = $consumption->material;
                    if ($material) {
                        $materialId = $material->id;
                        $materialName = $material->title ?? $material->formula_name ?? 'Unknown Material';
                        $materialCode = $material->item_code ?? $material->formula_code ?? 'N/A';
                        $consumableType = 'raw_material';
                    } else {
                        // material relationship returned null, try direct lookup
                        $rawProduct = RawProduct::withoutGlobalScopes()->find($consumption->material_id);
                        if ($rawProduct) {
                            $materialId = $rawProduct->id;
                            $materialName = $rawProduct->title;
                            $materialCode = $rawProduct->item_code;
                            $consumableType = 'raw_material';
                        } else {
                            // Check if it's a formulation
                            $formulation = Formulation::withoutGlobalScopes()->find($consumption->material_id);
                            if ($formulation) {
                                $materialId = $formulation->id;
                                $materialName = $formulation->formula_name ?? $formulation->name;
                                $materialCode = $formulation->formula_code;
                                $consumableType = 'formulation';
                            }
                        }
                    }
                }
                
                return [
                    'id' => $consumption->id,
                    'material_id' => $materialId,
                    'consumable_id' => $consumption->consumable_id,
                    'consumable_type' => $consumableType,
                    'material_name' => $materialName,
                    'material_code' => $materialCode,
                    'quantity' => $consumption->quantity,
                    'unit' => $consumption->unit,
                    'is_formula_item' => $consumption->is_formula_item ?? true,
                    'is_consumed' => $consumption->is_consumed,
                    'consumed_at' => $consumption->consumed_at ? $consumption->consumed_at->toISOString() : null,
                ];
            });

            return [
                'production_id' => $production->id,
                'batch_number' => $production->batch_number,
                'stage_id' => $stage->id,
                'stage_name' => $stage->name,
                'is_filling_stage' => $stage->is_filling_stage,
                'is_produced_good_stage' => $stage->is_produced_good_stage,
                'is_final_stage' => $stage->is_final_stage,
                'batch_size' => $production->no_of_quantity,
                'consumed_items' => $consumedItems,
                'total_planned_consumption' => $consumptions->sum('quantity'),
                'total_actual_consumption' => $consumptions->where('is_consumed', true)->sum('quantity'),
            ];
        }, 'Stage consumption retrieved successfully', 'Failed to retrieve stage consumption');
    }

    /**
     * Get formula materials/ingredients
     */
public function getFormulaMaterials($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $formula = Formulation::with(['currentVersion.ingredients.product', 'currentVersion.ingredients.unit'])
                ->findOrFail($formulaId);

            if (!$formula->current_version_id) {
                // Try to get the latest version
                $latestVersion = FormulationVersion::where('formulation_id', $formulaId)
                    ->with(['ingredients.product', 'ingredients.unit'])
                    ->orderBy('version_number', 'desc')
                    ->first();

                if (!$latestVersion) {
                    return [
                        'formula_id' => $formulaId,
                        'formula_name' => $formula->formula_name,
                        'formula_code' => $formula->formula_code,
                        'version' => null,
                        'formula_materials' => [],
                        'available_raw_materials' => [],
                        'message' => 'No version found for this formula',
                    ];
                }

                $version = $latestVersion;
            } else {
                $version = $formula->currentVersion;
            }

            // Get formula materials with required_quantity field
            $formulaMaterials = $version->ingredients->map(function ($ingredient) {
                // Get current stock for this material
                $currentStock = ProductStock::where('raw_product_id', $ingredient->raw_product_id)
                    ->where('company_id', auth()->user()->company_id ?? null)
                    ->where('branch_id', auth()->user()->branch_id ?? null)
                    ->sum('quantity');
                
                return [
                    'id' => $ingredient->id,
                    'raw_product_id' => $ingredient->raw_product_id,
                    'name' => $ingredient->product->title ?? 'Unknown',
                    'code' => $ingredient->product->code ?? null,
                    'required_quantity' => $ingredient->quantity, // Frontend expects required_quantity
                    'quantity' => $ingredient->quantity, // Keep for backward compatibility
                    'unit' => $ingredient->unit->name ?? 'kg',
                    'unit_id' => $ingredient->unit_id,
                    'cost' => $ingredient->cost ?? 0,
                    'total' => $ingredient->total ?? 0,
                    'current_stock' => round($currentStock, 2),
                ];
            });

            // Get formula material IDs to exclude from available materials
            $formulaMaterialIds = $version->ingredients->pluck('raw_product_id')->toArray();

            // Get available raw materials INCLUDING formula materials with their current stock
            $availableRawMaterials = RawProduct::with(['unit:id,name,short_name', 'rawProductCategory:id,name'])
                ->where('is_active', 1)
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($material) use ($formulaMaterialIds) {
                    // Get current stock for this material
                    $currentStock = ProductStock::where('raw_product_id', $material->id)
                        ->where('company_id', auth()->user()->company_id ?? null)
                        ->where('branch_id', auth()->user()->branch_id ?? null)
                        ->sum('quantity');

                    return [
                        'id' => $material->id,
                        'name' => $material->title ?? $material->formula_name ?? $material->name ?? 'Unknown',
                        'code' => $material->code ?? $material->item_code ?? $material->formula_code ?? null,
                        'current_stock' => round($currentStock, 2),
                        'unit' => $material->unit->name ?? 'kg',
                        'category' => $material->rawProductCategory->name ?? 'Raw',
                        'is_formula_item' => in_array($material->id, $formulaMaterialIds),
                    ];
                });

            // Initialize produced goods materials array
            $producedGoodsMaterials = [];

            // Get formulas that can be used as raw products (formula-level flag)
            $formulasAsRawProducts = Formulation::where('consider_as_raw_product', true)
                ->where('status', 'active')
                ->with(['category', 'currentVersion'])
                ->orderBy('created_at', 'DESC')
                ->get();

            foreach ($formulasAsRawProducts as $formulaAsRaw) {
                // Get available batches from product_stocks table (source of truth)
                $availableBatches = ProductStock::withoutGlobalScopes()
                    ->whereIn('stock_type', ['finish_goods', 'produced_good'])
                    ->where('quantity', '>', 0)
                    ->whereHas('production', function($q) use ($formulaAsRaw) {
                        $q->where('formula_id', $formulaAsRaw->id);
                    })
                    ->with(['production'])
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->groupBy('batch_number')
                    ->map(function ($stockRecords) use ($formulaAsRaw) {
                        $firstRecord = $stockRecords->first();
                        $batchProduction = $firstRecord->production;
                        $totalQuantity = $stockRecords->sum('quantity');
                        
                        if (!$batchProduction) {
                            return null;
                        }
                        
                        // Calculate unit cost from consumed items
                        $totalCost = 0;
                        $consumedItems = ItemConsumed::where('production_id', $batchProduction->id)->get();
                        foreach ($consumedItems as $item) {
                            $rawProduct = RawProduct::find($item->material_id);
                            if ($rawProduct) {
                                $unitPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                                $totalCost += $unitPrice * $item->consumed_quantity;
                            }
                        }
                        
                        $batchQuantity = $batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 1;
                        $unitCost = $batchQuantity > 0 ? round($totalCost / $batchQuantity, 4) : 0;
                        
                        return [
                            'production_id' => $batchProduction->id,
                            'batch_number' => $firstRecord->batch_number,
                            'batch_id' => $batchProduction->id,
                            'available_stock' => floatval($totalQuantity),
                            'total_produced' => floatval($batchProduction->no_of_quantity ?? $batchProduction->batch_size ?? 0),
                            'produced_date' => $batchProduction->created_at->toIso8601String(),
                            'formula_id' => $formulaAsRaw->id,
                            'batch_total_cost' => round($totalCost, 2),
                            'unit_cost' => $unitCost,
                            'unit_price' => round($unitCost, 2),
                        ];
                    })
                    ->filter()
                    ->values()
                    ->toArray();

                // Calculate total available stock across all batches
                $totalAvailableStock = array_sum(array_column($availableBatches, 'available_stock'));

                // Add all formulas with consider_as_raw_product = true
                // available_batches will be empty array if no batches exist yet
                $producedGoodsMaterials[] = [
                    'id' => $formulaAsRaw->id,
                    'raw_product_id' => null, // This is a formula, not a raw product
                    'name' => $formulaAsRaw->formula_name,
                    'code' => $formulaAsRaw->formula_code,
                    'unit' => 'KG', // Default unit
                    'category' => 'Finished Goods',
                    'formula_id' => $formulaAsRaw->id,
                    'formula_name' => $formulaAsRaw->formula_name,
                    'color_code' => $formulaAsRaw->color_code ?? null,
                    'consider_as_raw_product' => true,
                    'available_stock' => $totalAvailableStock,
                    'available_batches' => $availableBatches,
                    'batches_count' => count($availableBatches),
                ];
            }

            return [
                'formula_id' => $formula->id,
                'formula_name' => $formula->formula_name,
                'formula_code' => $formula->formula_code,
                'version_id' => $version->id,
                'version_number' => $version->version_number,
                'formula_materials' => $formulaMaterials,
                'produced_goods_materials' => array_values($producedGoodsMaterials),
                'available_raw_materials' => $availableRawMaterials,
                'total_materials' => $formulaMaterials->count(),
            ];
        }, 'Formula materials retrieved successfully', 'Failed to retrieve formula materials');
    }

    /**
     * Update stage consumption tracking when status is updated
     */
    private function updateStageConsumptionTracking($production, $stageId, $consumedItems)
    {
        // Get current stage to determine validation logic
        $currentStage = $production->currentStage;
        
        // For filling stages, validate each item based on its product type
        if ($currentStage && $currentStage->is_filling_stage) {
            Log::info("FILLING STAGE - Validating consumption based on product types", [
                'production_id' => $production->id,
                'stage_id' => $stageId,
                'consumed_items_count' => count($consumedItems)
            ]);
            
            // Calculate total produced goods available from previous stages
            $totalProducedGoods = StockTransaction::where('production_id', $production->id)
                ->where('stock_type', 'produced_good')
                ->sum('quantity_change');
                
            // Calculate already consumed in filling stages
            $alreadyConsumedInFilling = StockTransaction::where('production_id', $production->id)
                ->where('stock_type', 'finished_good')
                ->sum('quantity_change');
            
            $availableProducedGoods = $totalProducedGoods - $alreadyConsumedInFilling;
            $requestedProducedGoodsConsumption = 0;
            
            foreach ($consumedItems as $item) {
                $consumedQuantity = $item['consumed_quantity'] ?? $item['quantity'] ?? 0;
                
                // Skip items with invalid or empty consumed_quantity
                if ($consumedQuantity <= 0) {
                    continue;
                }
                
                // Check the product type from raw_products table
                $rawProduct = \App\Models\Inventory\RawProduct::find($item['material_id']);
                
                if ($rawProduct) {
                    // ALL raw products in filling stage are treated as raw materials (packing/filling materials)
                    // Parse notes to get actual number of items (drums) required
                    // consumed_quantity represents kg, but stock is tracked in drums
                    $requiredQuantity = $consumedQuantity;
                    $notes = $item['notes'] ?? '';
                    if (preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg\s*×\s*(\d+(?:\.\d+)?)\s*DRUM/i', $notes, $matches)) {
                        $requiredQuantity = floatval($matches[2]); // Number of drums
                    }
                    
                    Log::info("FILLING STAGE - Treating as raw material (packing/filling)", [
                        'material_id' => $item['material_id'],
                        'material_name' => $rawProduct->title,
                        'product_type' => $rawProduct->product_type,
                        'consumed_quantity_kg' => $consumedQuantity,
                        'required_quantity_drums' => $requiredQuantity
                    ]);
                    
                    // Validate against raw material stock in product_stocks table
                        $availableRawStock = ProductStock::where('raw_product_id', $item['material_id'])
                            ->where('stock_type', 'raw_product')
                        ->where('company_id', auth()->user()->company_id)
                        ->sum('quantity');
                        
                    if ($availableRawStock < $requiredQuantity) {
                        $unitTitle = optional($rawProduct->unit)->title ?? 'units';
                        throw new \Exception("Insufficient stock for '{$rawProduct->title}'. Available: {$availableRawStock} {$unitTitle}, Required: {$requiredQuantity} {$unitTitle}");
                    }
                } else {
                    // If raw product not found, check if it's a formulation (produced good)
                    $formulation = \App\Models\Manufacturing\Formulation::withoutGlobalScopes()->find($item['material_id']);
                    if ($formulation) {
                        Log::info("FILLING STAGE - Treating as produced good (formulation)", [
                            'material_id' => $item['material_id'],
                            'formulation_name' => $formulation->formula_name,
                            'consumed_quantity' => $consumedQuantity
                        ]);
                        $requestedProducedGoodsConsumption += $consumedQuantity;
                    } else {
                        Log::warning("FILLING STAGE - Unknown material type", [
                            'material_id' => $item['material_id'],
                            'consumed_quantity' => $consumedQuantity
                        ]);
                    }
                }
            }
            
            // Validate produced goods consumption only if there's any
            if ($requestedProducedGoodsConsumption > 0 && $requestedProducedGoodsConsumption > $availableProducedGoods) {
                throw new \Exception("Insufficient produced goods available for filling. Available: {$availableProducedGoods} kg, Requested: {$requestedProducedGoodsConsumption} kg");
            }
            
            // For filling stages, we don't add to raw material consumption tracking
            // Instead, we track it separately as filling consumption
            $this->trackFillingStageConsumption($production, $stageId, $consumedItems);
            return;
        }
        
        // Original validation for non-filling stages (raw material consumption)
        Log::info("NORMAL STAGE - Validating raw material consumption", [
            'production_id' => $production->id,
            'stage_id' => $stageId
        ]);
        
        // Validate total consumption doesn't exceed batch size
        $totalConsumed = ProductionStageConsumption::where('production_id', $production->id)
            ->where('is_consumed', true)
            ->sum('quantity');

        $additionalConsumption = 0;
        foreach ($consumedItems as $item) {
            $additionalConsumption += $item['consumed_quantity'] ?? $item['quantity'] ?? 0;
        }

        // Allow 1% tolerance for wastage
        $tolerance = $production->no_of_quantity * 0.01;
        if (($totalConsumed + $additionalConsumption) > ($production->no_of_quantity + $tolerance)) {
            throw new \Exception("Total consumption would exceed batch size. Current: {$totalConsumed} kg, Additional: {$additionalConsumption} kg, Batch Size: {$production->no_of_quantity} kg");
        }

        // Calculate cost per kg based on previous stage consumption
        $materialSummary = \App\Helpers\FillingCostCalculator::calculateTotalMaterialCost(
            $production->id,
            $stageId
        );

        // Determine division quantity based on production settings
        $useConsumedQuantity = $production->use_consumed_quantity_calculation ?? true;
        $divisionQuantity = $useConsumedQuantity 
            ? $materialSummary['total_kg'] 
            : ($production->batch_size ?? $materialSummary['total_kg']);
        
        if ($divisionQuantity <= 0) {
            $divisionQuantity = $materialSummary['total_kg'] > 0 ? $materialSummary['total_kg'] : 1;
        }

        $costPerKg = $materialSummary['total_kg'] > 0 
            ? $materialSummary['total_cost'] / $divisionQuantity 
            : 0;

        // Create consumption records
        foreach ($consumedItems as $item) {
            $quantity = $item['consumed_quantity'] ?? $item['quantity'] ?? 0;
            if ($quantity <= 0) continue;

            ProductionStageConsumption::create([
                'production_id' => $production->id,
                'pipeline_id' => $production->pipeline_id, // Add missing pipeline_id
                'pipeline_stage_id' => $stageId,
                'stage_id' => $stageId,
                'consumable_id' => $item['material_id'] ?? null,
                'consumable_type' => 'App\\Models\\Inventory\\RawProduct',
                'quantity' => $quantity,
                'cost_per_kg' => $costPerKg,
                'total_cost' => $quantity * $costPerKg,
                'is_consumed' => true,
                'consumed_at' => now(),
                'created_by' => auth()->id(),
            ]);
        }
    }

    /**
     * Track filling stage consumption separately from raw material consumption
     */
    private function trackFillingStageConsumption($production, $stageId, $consumedItems)
    {
        Log::info("FILLING STAGE - Tracking consumption", [
            'production_id' => $production->id,
            'stage_id' => $stageId,
            'consumed_items_count' => count($consumedItems)
        ]);

        // For filling stages, we track the consumption but don't validate against batch size
        // because we're consuming from produced goods, not raw materials
        foreach ($consumedItems as $item) {
            $quantity = $item['consumed_quantity'] ?? $item['quantity'] ?? 0;
            if ($quantity <= 0) continue;

            // Create a consumption record for tracking purposes
            ProductionStageConsumption::create([
                'production_id' => $production->id,
                'pipeline_id' => $production->pipeline_id, // Add missing pipeline_id
                'pipeline_stage_id' => $stageId,
                'stage_id' => $stageId,
                'consumable_id' => $item['material_id'] ?? null,
                'consumable_type' => 'App\\Models\\Inventory\\RawProduct',
                'quantity' => $quantity,
                'cost_per_kg' => 0, // Filling stage doesn't add raw material cost
                'total_cost' => 0,  // Cost is transferred from produced goods
                'is_consumed' => true,
                'consumed_at' => now(),
                'created_by' => auth()->id(),
                'notes' => 'Filling stage consumption - transferred from produced goods'
            ]);
        }

        Log::info("FILLING STAGE - Consumption tracking completed", [
            'production_id' => $production->id,
            'stage_id' => $stageId
        ]);
    }

    /**
     * Get material summary for production up to a specific stage (Task 5).
     * Returns total KG consumed, total cost, and breakdown by stage.
     *
     * @param int $productionId
     * @param Request $request - expects 'up_to_stage' query parameter
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMaterialSummary(int $productionId, Request $request)
    {
        return $this->doDBTransaction(function () use ($productionId, $request) {
            $request->validate([
                'up_to_stage' => 'required|integer|exists:pipeline_stages,id'
            ]);

            $upToStageId = $request->query('up_to_stage');
            
            // Use helper class to calculate material costs
            $summary = \App\Helpers\FillingCostCalculator::calculateTotalMaterialCost(
                $productionId,
                $upToStageId
            );

            return $summary;
        }, 'Material summary retrieved successfully', 'Failed to retrieve material summary');
    }

    /**
     * Calculate filling costs for production (Task 6).
     * Calculates material costs, packaging requirements, and total filling costs.
     *
     * @param int $productionId
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculateFillingCost(int $productionId, Request $request)
    {
        return $this->doDBTransaction(function () use ($productionId, $request) {
            $validated = $request->validate([
                'stage_id' => 'required|integer|exists:pipeline_stages,id',
                'packaging_item_id' => 'required|integer|exists:raw_products,id',
                'packaging_quantity' => 'required|integer|min:1',
                'capacity_per_item' => 'required|numeric|min:0.000001',
                'use_consumed_quantity' => 'sometimes|boolean'
            ]);

            // Validate capacity_per_item > 0
            if ($validated['capacity_per_item'] <= 0) {
                throw new \Exception("Capacity per item must be greater than 0");
            }

            // Validate packaging_quantity > 0
            if ($validated['packaging_quantity'] <= 0) {
                throw new \Exception("Quantity must be greater than 0");
            }

            // Get production details
            $production = Production::findOrFail($productionId);

            // Validate capacity * quantity <= available batch quantity
            // Use batch_size (which is now synchronized with no_of_quantity in produced good stages)
            // Fallback to no_of_quantity if batch_size is not set
            $availableBatchQuantity = $production->batch_size ?? $production->no_of_quantity;
            
            if ($availableBatchQuantity) {
                $totalCapacity = $validated['capacity_per_item'] * $validated['packaging_quantity'];
                if ($totalCapacity > $availableBatchQuantity) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Packaging capacity validation failed',
                        'errors' => [
                            'capacity_exceeds_batch' => "Total packaging capacity ({$totalCapacity} kg) exceeds available batch quantity ({$availableBatchQuantity} kg). Please reduce packaging quantity or capacity per item.",
                            'suggestions' => [
                                "Reduce packaging quantity from {$validated['packaging_quantity']} to " . floor($availableBatchQuantity / $validated['capacity_per_item']),
                                "Reduce capacity per item from {$validated['capacity_per_item']} kg to " . round($availableBatchQuantity / $validated['packaging_quantity'], 2) . " kg",
                                "Check if more material was produced in earlier stages"
                            ],
                            'batch_size' => $production->batch_size,
                            'no_of_quantity' => $production->no_of_quantity,
                            'available_quantity' => $availableBatchQuantity,
                            'total_capacity' => $totalCapacity,
                            'excess_amount' => $totalCapacity - $availableBatchQuantity
                        ]
                    ], 422);
                }
            }

            // Check stock availability for packaging item
            $availableStock = ProductStock::where('raw_product_id', $validated['packaging_item_id'])
                ->where('company_id', auth()->user()->company_id)
                ->where('branch_id', auth()->user()->branch_id)
                ->sum('quantity');

            if ($availableStock < $validated['packaging_quantity']) {
                $packagingItem = RawProduct::find($validated['packaging_item_id']);
                $itemName = $packagingItem ? $packagingItem->title : 'Unknown Item';
                return response()->json([
                    'success' => false,
                    'message' => 'Insufficient packaging stock',
                    'errors' => [
                        'insufficient_stock' => "Packaging item '{$itemName}' has insufficient stock.",
                        'details' => [
                            'available_quantity' => $availableStock,
                            'required_quantity' => $validated['packaging_quantity'],
                            'shortage' => $validated['packaging_quantity'] - $availableStock
                        ],
                        'suggestions' => [
                            "Reduce packaging quantity to {$availableStock} or less",
                            "Add more stock for packaging item '{$itemName}'",
                            "Choose a different packaging item with sufficient stock"
                        ],
                        'packaging_item' => [
                            'id' => $validated['packaging_item_id'],
                            'title' => $itemName
                        ]
                    ]
                ], 422);
            }

            // Default to true if not provided
            $useConsumedQuantity = $validated['use_consumed_quantity'] ?? true;

            // Use helper class to calculate complete filling cost
            $costBreakdown = \App\Helpers\FillingCostCalculator::calculateCompleteFillingCost(
                $productionId,
                $validated['stage_id'],
                $validated['packaging_item_id'],
                $validated['packaging_quantity'],
                $validated['capacity_per_item'],
                $useConsumedQuantity
            );

            return $costBreakdown;
        }, 'Filling cost calculated successfully', 'Failed to calculate filling cost');
    }

    /**
     * Get filling details for a production
     * 
     * @param int $productionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFillingDetails(int $productionId)
    {
        return $this->doDBTransaction(function () use ($productionId) {
            $production = Production::findOrFail($productionId);
            
            // Get filling workflows
            $fillingWorkflows = Workflow::where('source_type', Production::class)
                ->where('source_id', $productionId)
                ->whereHas('pipelineStage', function($query) {
                    $query->where('is_filling_stage', true);
                })
                ->with('pipelineStage')
                ->get();

            $fillingDetails = [];
            $totalFillingCost = 0;
            $totalItemsProduced = 0;

            foreach ($fillingWorkflows as $workflow) {
                // Get packaging materials from item_consumed table
                $packagingMaterials = \App\Models\ItemConsumed::where('workflow_id', $workflow->id)
                    ->where('is_formula_item', false)
                    ->get();
                
                foreach ($packagingMaterials as $consumed) {
                    // Get the material (RawProduct)
                    $material = \App\Models\Inventory\RawProduct::find($consumed->material_id);
                    if (!$material) continue;
                    
                    // Parse packing details from notes: "Packing: 2 items × 2 DRUM/item"
                    $packingCount = 0;
                    $qtyPerItem = 0;
                    $unit = $consumed->unit ?? 'UNIT';
                    
                    if ($consumed->notes && preg_match('/Packing: (\d+) items × (\d+(?:\.\d+)?)\s+(\w+)\/item/', $consumed->notes, $matches)) {
                        $packingCount = (int)$matches[1];
                        $qtyPerItem = (float)$matches[2];
                        $unit = $matches[3];
                    }
                    
                    // Calculate costs
                    $materialCost = ($material->value_per_unit ?? 0) * ($consumed->consumed_quantity ?? 0);
                    $materialCostPerItem = $packingCount > 0 ? $materialCost / $packingCount : 0;
                    $packagingCharge = 0; // Can be configured if needed
                    $totalCostPerItem = $materialCostPerItem + $packagingCharge;
                    $totalCost = $materialCost + ($packagingCharge * $packingCount);
                    
                    $fillingDetails[] = [
                        'workflow_id' => $workflow->id,
                        'stage_name' => $workflow->pipelineStage->name,
                        'stage_order' => $workflow->pipelineStage->order ?? 0,
                        'status' => $workflow->status,
                        'completed_at' => $workflow->completed_at,
                        'packaging_item' => [
                            'id' => $material->id,
                            'name' => $material->title,
                            'code' => $material->item_code ?? 'N/A',
                        ],
                        'capacity_per_item' => $qtyPerItem,
                        'items_used' => $packingCount,
                        'total_material_kg' => $consumed->consumed_quantity ?? 0,
                        'unit' => $unit,
                        'total_material_cost' => round($materialCost, 2),
                        'material_cost_per_item' => round($materialCostPerItem, 2),
                        'packaging_charge' => round($packagingCharge, 2),
                        'total_cost_per_item' => round($totalCostPerItem, 2),
                        'total_filling_cost' => round($totalCost, 2),
                        'packing_notes' => $consumed->notes,
                    ];
                    
                    $totalFillingCost += $totalCost;
                    $totalItemsProduced += $packingCount;
                }
            }

            return [
                'production_id' => $productionId,
                'production_batch' => $production->batch_number,
                'total_filling_cost' => round($totalFillingCost, 2),
                'total_items_produced' => $totalItemsProduced,
                'filling_details' => $fillingDetails,
                'summary' => [
                    'total_stages' => count($fillingWorkflows),
                    'completed_stages' => $fillingWorkflows->where('status', 'completed')->count(),
                    'total_cost' => round($totalFillingCost, 2),
                    'total_items' => $totalItemsProduced,
                ]
            ];
        }, 'Filling details retrieved successfully', 'Failed to retrieve filling details');
    }

    /**
     * Get production stages with workflow details
     */
    private function getProductionStages($productionId)
    {
        $workflows = Workflow::with(['pipelineStage', 'assignedTo'])
            ->where('source_type', 'App\\Models\\Manufacturing\\Production')
            ->where('source_id', $productionId)
            ->orderBy('pipeline_stage_id')
            ->get();

        return $workflows->map(function ($workflow) {
            return [
                'id' => $workflow->id,
                'stage_id' => $workflow->pipeline_stage_id,
                'stage_name' => $workflow->pipelineStage->name,
                'stage_order' => $workflow->pipelineStage->order ?? 0,
                'is_filling_stage' => $workflow->pipelineStage->is_filling_stage ?? false,
                'status' => $workflow->status,
                'progress' => $workflow->progress ?? 0,
                'assigned_to' => $workflow->assignedTo ? [
                    'id' => $workflow->assignedTo->id,
                    'name' => $workflow->assignedTo->name,
                ] : null,
                'started_at' => $workflow->started_at,
                'completed_at' => $workflow->completed_at,
                'operator_notes' => $workflow->operator_notes,
                'quality_check' => $workflow->quality_check ?? false,
            ];
        });
    }

    /**
     * Get consumed materials with cost details
     */
    private function getConsumedMaterials($productionId)
    {
        $consumedItems = ItemConsumed::with(['material', 'stage'])
            ->where('production_id', $productionId)
            ->orderBy('created_at')
            ->get();

        return $consumedItems->map(function ($item) {
            $material = $item->material;
            $unitPrice = 0;
            
            if ($material) {
                $unitPrice = getValuatedUnitPrice($material->id, 'opening_price');
            }

            return [
                'id' => $item->id,
                'material_id' => $item->material_id,
                'material_name' => $material ? $material->title : 'Unknown Material',
                'material_code' => $material ? $material->item_code : 'N/A',
                'consumed_quantity' => $item->consumed_quantity,
                'unit' => $item->unit,
                'unit_price' => $unitPrice,
                'total_cost' => round($unitPrice * $item->consumed_quantity, 2),
                'is_formula_item' => $item->is_formula_item,
                'stage_name' => $item->stage ? $item->stage->name : 'Unknown Stage',
                'consumed_at' => $item->consumed_at,
                'consumed_by' => $item->consumed_by,
                'notes' => $item->notes,
            ];
        });
    }

    /**
     * Calculate production costs
     */
    private function calculateProductionCost($productionId)
    {
        $consumedItems = ItemConsumed::with('material')
            ->where('production_id', $productionId)
            ->get();

        $totalCost = 0;
        $materialBreakdown = [];

        foreach ($consumedItems as $item) {
            if (!$item->material) continue;
            
            $unitPrice = getValuatedUnitPrice($item->material->id, 'opening_price');
            $itemCost = $unitPrice * $item->consumed_quantity;
            $totalCost += $itemCost;

            $materialBreakdown[] = [
                'material_id' => $item->material_id,
                'material_name' => $item->material->title,
                'consumed_quantity' => $item->consumed_quantity,
                'unit_price' => $unitPrice,
                'total_cost' => round($itemCost, 2),
            ];
        }

        $production = Production::find($productionId);
        $unitCost = $production && $production->no_of_quantity > 0 ? $totalCost / $production->no_of_quantity : 0;

        return [
            'total_cost' => round($totalCost, 2),
            'unit_cost' => round($unitCost, 4),
            'material_breakdown' => $materialBreakdown,
        ];
    }

    /**
     * Get stock information for production
     */
    private function getProductionStockInfo($productionId)
    {
        $production = Production::find($productionId);
        
        // Get produced goods stock
        $producedStock = ProductStock::where('production_id', $productionId)
            ->where('stock_type', 'finish_goods')
            ->sum('quantity');

        // Get consumed stock (materials used)
        $consumedStock = ItemConsumed::where('production_id', $productionId)
            ->sum('consumed_quantity');

        // Calculate remaining stock
        $remainingStock = max(0, $producedStock - $consumedStock);

        return [
            'produced_quantity' => $producedStock,
            'consumed_quantity' => $consumedStock,
            'remaining_quantity' => $remainingStock,
            'batch_size' => $production ? $production->batch_size : 0,
            'target_quantity' => $production ? $production->no_of_quantity : 0,
        ];
    }

    /**
     * Get filling/packaging details for print
     */
    private function getFillingDetailsForPrint($productionId)
    {
        // Get filling workflow IDs
        $fillingWorkflowIds = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
            ->where('source_id', $productionId)
            ->whereHas('pipelineStage', function($query) {
                $query->where('is_filling_stage', true);
            })
            ->pluck('id');

        if ($fillingWorkflowIds->isEmpty()) {
            return null;
        }

        // Get consumed items for filling workflows
        $consumedItems = ItemConsumed::with(['material', 'stage'])
            ->where('production_id', $productionId)
            ->whereIn('workflow_id', $fillingWorkflowIds)
            ->whereHas('material', function($query) {
                $query->whereIn('product_type', ['filling-material', 'packing-material']);
            })
            ->get();

        if ($consumedItems->isEmpty()) {
            return null;
        }

        $fillingDetails = [];
        $totalItemsFilled = 0;

        foreach ($consumedItems as $consumed) {
            // Parse details from notes: "Packing: 2 kg × 1 DRUM"
            $kgPerDrum = 0;
            $numDrums = 0;
            
            if ($consumed->notes && preg_match('/Packing:\s*(\d+(?:\.\d+)?)\s*kg\s*×\s*(\d+(?:\.\d+)?)\s*DRUM/i', $consumed->notes, $matches)) {
                $kgPerDrum = floatval($matches[1]);
                $numDrums = intval($matches[2]);
            }

            $fillingDetails[] = [
                'material_id' => $consumed->material_id,
                'material_name' => $consumed->material->title,
                'kg_per_drum' => $kgPerDrum,
                'num_drums' => $numDrums,
                'total_kg_filled' => $consumed->consumed_quantity,
                'unit' => $consumed->unit,
                'notes' => $consumed->notes,
                'stage_name' => $consumed->stage ? $consumed->stage->name : 'Unknown Stage',
            ];

            $totalItemsFilled += $numDrums;
        }

        return [
            'total_items_filled' => $totalItemsFilled,
            'filling_details' => $fillingDetails,
        ];
    }

    /**
     * Calculate completion percentage based on stages
     */
    private function calculateCompletionPercentage($productionId)
    {
        $totalStages = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
            ->where('source_id', $productionId)
            ->count();

        $completedStages = Workflow::where('source_type', 'App\\Models\\Manufacturing\\Production')
            ->where('source_id', $productionId)
            ->where('status', 'completed')
            ->count();

        return $totalStages > 0 ? round(($completedStages / $totalStages) * 100, 2) : 0;
    }
}
