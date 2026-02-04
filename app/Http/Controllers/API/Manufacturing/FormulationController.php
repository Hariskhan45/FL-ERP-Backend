<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\Formulation;
use App\Models\Manufacturing\FormulationVersion;
use App\Models\Manufacturing\VersionIngredient;
use App\Models\Manufacturing\VersionCost;
use App\Models\Manufacturing\Production;
use App\Models\Manufacturing\ProductCategory;
use App\Models\Manufacturing\ColorCode;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\User;
use App\Models\Inventory\RawProduct;
use App\Models\Inventory\Unit;
use Illuminate\Http\Request;
use App\Models\Manufacturing\VersionChange;
use Illuminate\Support\Str;
use App\Models\Inventory\RawProductCategory;

class FormulationController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Formulation::with([
                'category',
                'colorCode',
                'versions' => function($query) {
                    $query->orderBy('created_at', 'desc');
                },
                'currentVersion.ingredients.rawProduct',
                'currentVersion.ingredients.unit',
                'currentVersion.ingredients.subunit',
                'versionCosts' => function($query) {
                    $query->latest();
                },
                'approvedBy:id,name,email',
                'creator:id,name,email',
                'updater:id,name,email',
                'attachments'
            ])
            ->active()
            ->where('status', '!=', 'archived')
            ->orderBy('created_at', 'desc')
            ->get();
        }, 'Formulations retrieved successfully', 'Failed to retrieve formulations');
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
    public function store(Request $request)
    {
        // Basic validation
        $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:product_categories,id',
            'base_color' => 'nullable|string|max:100',
            'consider_as_raw_product' => 'sometimes|boolean',
            'raw_products' => 'required|array|min:1',
            'raw_products.*.raw_product_id' => 'required|exists:raw_products,id',
            'raw_products.*.quantity' => 'required|numeric|min:0.000001',
            'raw_products.*.unit_id' => 'required|exists:units,id',
            'raw_products.*.cost' => 'required|numeric|min:0',
            'raw_products.*.total' => 'required|numeric|min:0',
            'batch_size' => 'nullable|numeric|min:0',
            'labor_cost' => 'nullable|numeric|min:0',
            'overhead_cost' => 'nullable|numeric|min:0',
            'request_for_approval' => 'nullable|integer|exists:users,id',
            // Version-related validation
            'version' => 'required|string|max:20',
            'version_type' => 'required|in:major,minor,patch',
            'change_summary' => 'nullable|string|max:500',
            'change_notes' => 'nullable|string',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            // Check for duplicate formula (same name + base_color + category)
            $formulaName = $request->name;
            $existingFormula = Formulation::where('formula_name', $formulaName)
                ->where('base_color', $request->base_color)
                ->where('category_id', $request->category_id)
                ->where('status', '!=', 'archived')
                ->first();

            if ($existingFormula) {
                throw new \Exception('A formulation with the same name, base color, and category already exists.');
            }

            // Generate code
            $codeData = generateCode('formulations');

            // Create formulation
            $formulation = new Formulation();
            $formulation->formula_name = $formulaName;
            $formulation->formula_code = $request->code;
            $formulation->category_id = $request->category_id;
            
            // Handle color_code_id mapping from base_color if color_code_id is not provided
            if ($request->color_code_id) {
                $formulation->color_code_id = $request->color_code_id;
            } elseif ($request->base_color) {
                // Try to find color code by code field first, then by name (case-insensitive)
                $colorCodeQuery = ColorCode::query()->active();
                
                // If base_color_category_id is provided, filter by category
                if ($request->base_color_category_id) {
                    $colorCodeQuery->where('code_category_id', $request->base_color_category_id);
                }
                
                // Search by code field first (exact match), then by name (partial match)
                $colorCode = $colorCodeQuery->where(function($query) use ($request) {
                    $query->where('code', $request->base_color)
                          ->orWhere('name', 'LIKE', '%' . $request->base_color . '%')
                          ->orWhere('name', 'LIKE', $request->base_color);
                })->first();
                
                $formulation->color_code_id = $colorCode ? $colorCode->id : null;
            } else {
                $formulation->color_code_id = null;
            }
            $formulation->type = $request->type ?? null;
            $formulation->base_color = $request->base_color ?? null;
            $formulation->version = $request->version ?? '1.0.0';
            $formulation->lab_reference = $request->lab_reference ?? null;
            
            // Handle request_for_approval mapping
            if ($request->request_for_approval) {
                $formulation->approved_by_id = $request->request_for_approval;
                $formulation->current_state = 'need_review';
            } else {
                $formulation->current_state = $request->current_state ?? 'pending';
            }
            $formulation->status = $request->status ?? 'active';
            $formulation->consider_as_raw_product = isset($request->consider_as_raw_product) 
                ? filter_var($request->consider_as_raw_product, FILTER_VALIDATE_BOOLEAN) 
                : false;
            $formulation->company_id = $request->company_id ?? null;
            $formulation->branch_id = $request->branch_id ?? null;
            $formulation->created_by = auth()->id();
            $formulation->save();

            // Create initial formulation version
            $formulationVersion = $formulation->versions()->create([
                'version_number' => $request->version ?? '1.0.0',
                'version_type' => $request->version_type ?? 'major',
                'is_current' => true,
                'is_approved' => false, // New formulations are not approved by default
                'change_summary' => $request->change_summary ?? 'Initial formulation version',
                'change_notes' => $request->change_notes ?? 'Initial formulation created',
                'created_by' => auth()->id(),
                'approved_by' => null, // No approval at creation time
                'approved_at' => null, // No approval at creation time
                'company_id' => $request->company_id ?? null,
                'branch_id' => $request->branch_id ?? null,
            ]);

            // Update formulation with current version
            $formulation->current_version_id = $formulationVersion->id;
            $formulation->save();

            // Create version ingredients from raw_products
            $rawProducts = $request->raw_products ?? [];
            $totalMaterialCost = 0;
            
            foreach ($rawProducts as $rawProduct) {
                $ingredient = $formulationVersion->ingredients()->create([
                    'formulation_id' => $formulation->id,
                    'lab_reference' => $request->lab_reference ?? null,
                    'raw_product_id' => $rawProduct['raw_product_id'],
                    'quantity' => $rawProduct['quantity'],
                    'unit_id' => $rawProduct['unit_id'],
                    'subunit_id' => $rawProduct['subunit_id'] ?? null,
                    'cost' => $rawProduct['unit_price'] ?? $rawProduct['cost'] ?? 0,
                    'total' => $rawProduct['total'] ?? 0,
                    'percentage' => $rawProduct['percentage'] ?? null,
                    'company_id' => $request->company_id ?? null,
                    'branch_id' => $request->branch_id ?? null,
                    'created_by' => auth()->id(),
                ]);
                
                $totalMaterialCost += $ingredient->total;
            }

            // Create version costs
            $batchSize = $request->batch_size ?? 100;
            $laborCost = $request->labor_cost ?? 0;
            $overheadCost = $request->overhead_cost ?? 0;
            $totalCost = $totalMaterialCost + $laborCost + $overheadCost;
            
            $formulationVersion->cost()->create([
                'formulation_id' => $formulation->id,
                'material_cost' => $totalMaterialCost,
                'labor_cost' => $laborCost,
                'overhead_cost' => $overheadCost,
                'total_cost' => $totalCost,
                'cost_per_unit' => $batchSize > 0 ? $totalCost / $batchSize : 0,
                'cost_per_kg' => $request->cost_per_kg ?? null,
                'batch_size' => $batchSize,
                'calculated_at' => now(),
                'currency' => $request->currency ?? 'AED',
            ]);

            // Handle attachments if provided
            if ($request->has('attachments') && is_array($request->attachments)) {
                foreach ($request->attachments as $attachment) {
                    if (isset($attachment['file']) || isset($attachment['document'])) {
                        $file = $attachment['file'] ?? $attachment['document'];
                        $fileId = uploadMedia($file, 'formulation');
                        
                        if ($fileId) {
                            $formulation->attachments()->create([
                                'name' => $attachment['name'],
                                'file_id' => $fileId,
                                'source_id' => $formulation->id,
                                'source_type' => Formulation::class,
                                'attachment_for' => 'formulation',
                                'description' => $attachment['description'] ?? null,
                            ]);
                        }
                    }
                }
            }

            // Record activity
            $this->recordActivity($formulation, 'Formulation created with code: ' . $formulation->formula_code, \App\Enums\EventTypeEnum::CREATED->value);

            return $formulation->load([
                'category', 
                'currentVersion.ingredients.rawProduct', 
                'currentVersion.ingredients.unit',
                'currentVersion.cost',
                'colorCode', 
                'attachments'
            ]);
        }, 'Formulation Created', 'Formulation Creation Failed');
    }

    /**
     * Display detailed formulation information with version control
     * 
     * @param Request $request
     * @param int $id - Formulation ID
     * @param int|null $versionId - Optional specific version ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request, $id, $versionId = null)
    {
        return $this->doDBTransaction(
            function () use ($request, $id, $versionId) {
                // Get formulation with basic info
                // $formulation = Formulation::select([
                //     'id', 'formula_name','formula_code', 'type', 'is_active', 'created_at', 'updated_at'
                // ])->findOrFail($id);

                $formulation = Formulation::with(['versions', 'formulationItems'])->findOrFail($id);

                // Get all versions for dropdown
                $allVersions = FormulationVersion::select([
                    'id', 'version_number', 'version_type', 'is_current', 'is_approved',
                    'change_summary', 'change_notes', 'created_at', 'created_by', 'approved_by', 'approved_at'
                ])
                ->where('formulation_id', $id)
                ->with(['createdBy:id,name', 'approvedBy:id,name'])
                ->orderBy('created_at', 'desc')
                ->get();

                // Determine which version to show
                if ($versionId) {
                    $selectedVersion = $allVersions->firstWhere('id', $versionId);
                    if (!$selectedVersion) {
                        throw new \Exception('Version not found');
                    }
                } else {
                    // Get current version
                    $selectedVersion = $allVersions->firstWhere('is_current', true);
                    if (!$selectedVersion) {
                        throw new \Exception('No current version found');
                    }
                }
                

               // Get version ingredients with material details
                $ingredients = VersionIngredient::select([
                    'id', 'version_id', 'formulation_id', 'raw_product_id', 
                    'quantity', 'unit_id', 'subunit_id', 'percentage', 'cost', 'total'
                ])
                ->where('version_id', $selectedVersion->id)
                ->with([
                    'rawProduct:id,title,item_code,unit_id,raw_product_category_id,is_active',
                    'rawProduct.rawProductCategory:id,name',
                    'unit:id,name,short_name',
                    'subunit:id,name,short_name'
                ])
                ->orderBy('percentage', 'desc')
                ->get();

                // Get version costs
                $versionCosts = VersionCost::where('version_id', $selectedVersion->id)->first();

                // Calculate optimization data for ingredients
                $ingredientsWithOptimization = $this->calculateIngredientsOptimization($ingredients);
                
                // Get cost breakdown and totals
                $costBreakdown = $this->calculateCostBreakdown($ingredientsWithOptimization, $versionCosts);
                
                // Get version history and changes
                $versionHistory = $this->getVersionHistory($selectedVersion->id);
                
                // Get optimization summary
                $optimizationSummary = $this->getOptimizationSummary($ingredientsWithOptimization, $costBreakdown);

                // Format versions for dropdown
                $versionsForDropdown = $allVersions->map(function ($version) {
                    return [
                        'id' => $version->id,
                        'version_number' => $version->version_number,
                        'version_type' => $version->version_type,
                        'is_current' => $version->is_current,
                        'is_approved' => $version->is_approved,
                        'change_summary' => $version->change_summary,
                        'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                        'created_by' => $version->createdBy ? $version->createdBy->name : null,
                        'approved_by' => $version->approvedBy ? $version->approvedBy->name : null,
                        'approved_at' => $version->approved_at ? $version->approved_at->format('Y-m-d H:i:s') : null,
                        'display_text' => $this->formatVersionDisplayText($version)
                    ];
                });

                // Record activity
                $this->recordActivity($formulation, 'Formulation detail retrieved', \App\Enums\EventTypeEnum::DETAIL_RETRIEVED->value);

                // Build response data
                return [
                    // Basic formulation info
                    'formulation' => [
                        'id' => $formulation->id,
                        'name' => $formulation->formula_name,
                        'type' => $formulation->type,
                        'status' => $formulation->status,
                        'formula_code' => $formulation->formula_code,
                        'is_active' => $formulation->is_active,
                        'created_at' => $formulation->created_at->format('Y-m-d H:i:s'),
                        'updated_at' => $formulation->updated_at->format('Y-m-d H:i:s')
                    ],
                    
                    // Version information
                    'current_version' => [
                        'id' => $selectedVersion->id,
                        'version_number' => $selectedVersion->version_number,
                        'version_type' => $selectedVersion->version_type,
                        'is_current' => $selectedVersion->is_current,
                        'is_approved' => $selectedVersion->is_approved,
                        'change_summary' => $selectedVersion->change_summary,
                        'change_notes' => $selectedVersion->change_notes,
                        'created_at' => $selectedVersion->created_at->format('Y-m-d H:i:s'),
                        'created_by' => $selectedVersion->createdBy ? $selectedVersion->createdBy->name : null,
                        'approved_by' => $selectedVersion->approvedBy ? $selectedVersion->approvedBy->name : null,
                        'approved_at' => $selectedVersion->approved_at ? $selectedVersion->approved_at->format('Y-m-d H:i:s') : null
                    ],
                    
                    // All versions for dropdown
                    'versions' => $versionsForDropdown,
                    
                    // Ingredients with optimization data
                    'ingredients' => $ingredientsWithOptimization,
                    
                    // Cost information
                    'costs' => [
                        'version_costs' => $versionCosts ? [
                            'id' => $versionCosts->id,
                            'material_cost' => (float) $versionCosts->material_cost,
                            'labor_cost' => (float) $versionCosts->labor_cost,
                            'overhead_cost' => (float) $versionCosts->overhead_cost,
                            'total_cost' => (float) $versionCosts->total_cost,
                            'cost_per_unit' => (float) $versionCosts->cost_per_unit,
                            'cost_per_kg' => (float) $versionCosts->cost_per_kg,
                            'batch_size' => (float) $versionCosts->batch_size,
                            'currency' => $versionCosts->currency,
                            'calculated_at' => $versionCosts->calculated_at ? $versionCosts->calculated_at->format('Y-m-d H:i:s') : null
                        ] : null,
                        'breakdown' => $costBreakdown,
                        'optimization_summary' => $optimizationSummary
                    ],
                    
                    // Version history and changes
                    'version_history' => $versionHistory,
                    
                    // Statistics
                    'statistics' => [
                        'total_versions' => $allVersions->count(),
                        'total_ingredients' => $ingredients->count(),
                        'approved_versions' => $allVersions->where('is_approved', true)->count(),
                        'last_modified' => $selectedVersion->created_at->format('Y-m-d H:i:s'),
                        'has_optimization_potential' => $optimizationSummary['has_potential']
                    ]
                ];
            },
            'Formulation details retrieved successfully.',
            'Failed to retrieve formulation details.'
        );
    }

    private function calculateIngredientsOptimization($ingredients)
{
    $optimizedIngredients = [];

    foreach ($ingredients as $ingredient) {
        // If cost field contains unit price (as per your store method):
        $savedUnitPrice = (float) $ingredient->cost;
        $savedTotalCost = $savedUnitPrice * $ingredient->quantity;
        
        // Current calculation
        $currentValuatedPrice = getValuatedUnitPrice($ingredient->raw_product_id, 'opening_price');
        $optimizedTotalCost = $ingredient->quantity * $currentValuatedPrice;
        
        // FIXED: Compare total vs total
        $costDifference = $optimizedTotalCost - $savedTotalCost;
        $percentageChange = $savedTotalCost > 0 ? (($costDifference / $savedTotalCost) * 100) : 0;

        // Get unit and subunit information
        $unit = $ingredient->unit;
        $subunit = $ingredient->subunit;

        $optimizedIngredients[] = [
            'id' => $ingredient->id,
            'raw_product_id' => $ingredient->raw_product_id,
            'material' => [
                'id' => $ingredient->rawProduct ? $ingredient->rawProduct->id : null,
                'name' => $ingredient->rawProduct ? $ingredient->rawProduct->title : 'Unknown Material',
                'sku' => $ingredient->rawProduct ? $ingredient->rawProduct->item_code : null,
                'unit' => $unit ? $unit->name : 'Unknown Unit',
                'category' => $ingredient->rawProduct && $ingredient->rawProduct->rawProductCategory 
                    ? $ingredient->rawProduct->rawProductCategory->name 
                    : null,
                'is_active' => $ingredient->rawProduct ? $ingredient->rawProduct->is_active : false
            ],
            'formulation_data' => [
                'quantity' => (float) $ingredient->quantity,
                'unit_id' => $ingredient->unit_id,
                'unit' => $unit ? [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'symbol' => $unit->short_name
                ] : null,
                'subunit_id' => $ingredient->subunit_id,
                'subunit' => $subunit ? [
                    'id' => $subunit->id,
                    'name' => $subunit->name,
                    'symbol' => $subunit->short_name
                ] : null,
                'percentage' => $ingredient->percentage ? (float) $ingredient->percentage : null,
                'cost' => (float) $ingredient->cost,
                'total' => (float) $ingredient->total,
                'processing_notes' => null
            ],
            'cost_data' => [
                'current_total_cost' => $savedTotalCost,  // ✅ Use calculated total
                'current_unit_price' => $savedUnitPrice,  // ✅ Use saved unit price
                'optimized_unit_price' => $currentValuatedPrice,
                'optimized_total_cost' => $optimizedTotalCost,
                'cost_difference' => $costDifference,
                'percentage_change' => $percentageChange,
                'has_optimization' => abs($costDifference) > 0.01,
                'optimization_type' => $costDifference > 0 ? 'increase' : ($costDifference < 0 ? 'decrease' : 'no_change')
            ],
            'display_data' => [
                'formatted_quantity' => number_format($ingredient->quantity, 4) . ' ' . ($unit ? $unit->short_name : 'Unit'),
                'formatted_current_cost' => number_format($savedTotalCost, 2),  // ✅ Show total cost
                'formatted_optimized_cost' => number_format($optimizedTotalCost, 2),
                'formatted_difference' => ($costDifference >= 0 ? '+' : '') . number_format($costDifference, 2),
                'formatted_percentage' => ($percentageChange >= 0 ? '+' : '') . number_format($percentageChange, 1) . '%'
            ]
        ];
    }

    return $optimizedIngredients;
}

    /**
     * Calculate cost breakdown and totals
     * 
     * @param array $ingredients
     * @param VersionCost|null $versionCosts
     * @return array
     */
    private function calculateCostBreakdown($ingredients, $versionCosts)
    {
        $currentMaterialCost = array_sum(array_column(array_column($ingredients, 'cost_data'), 'current_total_cost'));
        $optimizedMaterialCost = array_sum(array_column(array_column($ingredients, 'cost_data'), 'optimized_total_cost'));
        
        $laborCost = $versionCosts ? (float) $versionCosts->labor_cost : 0;
        $overheadCost = $versionCosts ? (float) $versionCosts->overhead_cost : 0;
        $batchSize = $versionCosts ? (float) $versionCosts->batch_size : 100;
        $currency = $versionCosts ? $versionCosts->currency : 'AED';

        $currentTotalCost = $currentMaterialCost + $laborCost + $overheadCost;
        $optimizedTotalCost = $optimizedMaterialCost + $laborCost + $overheadCost;
        $totalCostDifference = $optimizedTotalCost - $currentTotalCost;

        return [
            'current' => [
                'material_cost' => $currentMaterialCost,
                'labor_cost' => $laborCost,
                'overhead_cost' => $overheadCost,
                'total_cost' => $currentTotalCost,
                'cost_per_unit' => $batchSize > 0 ? ($currentTotalCost / $batchSize) : 0,
                'cost_per_kg' => $versionCosts ? (float) $versionCosts->cost_per_kg : 0
            ],
            'optimized' => [
                'material_cost' => $optimizedMaterialCost,
                'labor_cost' => $laborCost, // Same as current
                'overhead_cost' => $overheadCost, // Same as current
                'total_cost' => $optimizedTotalCost,
                'cost_per_unit' => $batchSize > 0 ? ($optimizedTotalCost / $batchSize) : 0,
                'cost_per_kg' => $batchSize > 0 ? ($optimizedTotalCost / $batchSize) : 0 // Recalculated
            ],
            'difference' => [
                'material_cost' => $optimizedMaterialCost - $currentMaterialCost,
                'total_cost' => $totalCostDifference,
                'percentage' => $currentTotalCost > 0 ? (($totalCostDifference / $currentTotalCost) * 100) : 0
            ],
            'batch_info' => [
                'batch_size' => $batchSize,
                'currency' => $currency,
                'calculated_at' => $versionCosts && $versionCosts->calculated_at 
                    ? $versionCosts->calculated_at->format('Y-m-d H:i:s') 
                    : null
            ]
        ];
    }

    /**
     * Get version history and changes
     * 
     * @param int $versionId
     * @return array
     */
    private function getVersionHistory($versionId)
    {
        // Get changes FROM this version (what changed when this version was created)
        $changesFrom = VersionChange::where('to_version_id', $versionId)
            ->with(['rawProduct:id,title,item_code'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Get changes TO this version (what changes were made after this version)
        $changesTo = VersionChange::where('from_version_id', $versionId)
            ->with(['rawProduct:id,title,item_code'])
            ->orderBy('created_at', 'desc')
            ->get();

        $formatChange = function($change) {
            return [
                'id' => $change->id,
                'change_type' => $change->change_type,
                'material' => $change->rawProduct ? [
                    'id' => $change->rawProduct->id,
                    'name' => $change->rawProduct->title,
                    'sku' => $change->rawProduct->item_code
                ] : null,
                'old_quantity' => $change->old_quantity ? (float) $change->old_quantity : null,
                'new_quantity' => $change->new_quantity ? (float) $change->new_quantity : null,
                'old_cost' => $change->old_cost ? (float) $change->old_cost : null,
                'new_cost' => $change->new_cost ? (float) $change->new_cost : null,
                'old_unit' => $change->old_unit,
                'new_unit' => $change->new_unit,
                'change_description' => $change->change_description,
                'created_at' => $change->created_at->format('Y-m-d H:i:s')
            ];
        };

        return [
            'changes_in_this_version' => $changesFrom->map($formatChange)->toArray(),
            'changes_after_this_version' => $changesTo->map($formatChange)->toArray(),
            'total_changes' => $changesFrom->count() + $changesTo->count()
        ];
    }

    /**
     * Get optimization summary
     * 
     * @param array $ingredients
     * @param array $costBreakdown
     * @return array
     */
    private function getOptimizationSummary($ingredients, $costBreakdown)
    {
        $ingredientsWithOptimization = array_filter($ingredients, function($ingredient) {
            return $ingredient['cost_data']['has_optimization'];
        });

        $increasedCostIngredients = array_filter($ingredientsWithOptimization, function($ingredient) {
            return $ingredient['cost_data']['cost_difference'] > 0;
        });

        $decreasedCostIngredients = array_filter($ingredientsWithOptimization, function($ingredient) {
            return $ingredient['cost_data']['cost_difference'] < 0;
        });

        return [
            'has_potential' => count($ingredientsWithOptimization) > 0,
            'total_ingredients_affected' => count($ingredientsWithOptimization),
            'cost_increases' => count($increasedCostIngredients),
            'cost_decreases' => count($decreasedCostIngredients),
            'total_savings_potential' => $costBreakdown['difference']['total_cost'],
            'material_savings_potential' => $costBreakdown['difference']['material_cost'],
            'savings_percentage' => $costBreakdown['difference']['percentage'],
            'recommendation' => $this->getOptimizationRecommendation($costBreakdown['difference']['total_cost'])
        ];
    }

   /**
 * Get optimization recommendation based on percentage change
 * 
 * @param float $percentageChange
 * @return string
 */
private function getOptimizationRecommendation($percentageChange)
{
    $absChange = abs($percentageChange);
    
    if ($absChange > 20) {
        return 'Critical cost change detected. Immediate review and approval required before applying optimization.';
    } elseif ($absChange > 15) {
        return 'Significant cost change detected. Review suppliers and consider alternatives before optimization.';
    } elseif ($absChange > 10) {
        return 'Notable cost change. Verify prices and apply optimization with management approval.';
    } elseif ($absChange > 5) {
        return 'Moderate cost change detected. Safe to apply optimization with standard approval.';
    } elseif ($absChange > 1) {
        return 'Minor cost adjustment detected. Optimization can be applied immediately.';
    } else {
        return 'Minimal cost impact. No immediate action required.';
    }
}


    /**
     * Format version display text for dropdown
     * 
     * @param FormulationVersion $version
     * @return string
     */
    private function formatVersionDisplayText($version)
    {
        $text = "v{$version->version_number}";
        
        if ($version->is_current) {
            $text .= " (Current)";
        }
        
        if (!$version->is_approved) {
            $text .= " (Pending Approval)";
        }
        
        $text .= " - " . $version->created_at->format('M d, Y');
        
        if ($version->change_summary) {
            $text .= " - " . Str::limit($version->change_summary, 30);
        }
        
        return $text;
    }

    /**
     * API 1: Get all versions for dropdown (your existing API)
     * GET /api/formulas/formulation/{id}/versions
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFormulationVersions($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $formulation = Formulation::select('id', 'formula_name', 'formula_code', 'type')
                ->findOrFail($id);

            $versions = FormulationVersion::select([
                'id', 'formulation_id', 'version_number', 'version_type', 
                'is_current', 'is_approved', 'change_summary', 'change_notes',
                'created_by', 'approved_by', 'approved_at', 'created_at'
            ])
            ->where('formulation_id', $id)
            ->with(['createdBy:id,name', 'approvedBy:id,name'])
            ->orderBy('created_at', 'desc')
            ->get();

            // Format versions for dropdown
            $formattedVersions = $versions->map(function ($version) {
                return [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'change_summary' => $version->change_summary,
                    'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                    'created_by' => $version->createdBy ? $version->createdBy->name : null,
                    'display_text' => $this->formatVersionDisplayText($version)
                ];
            });

            return [
                'formulation' => $formulation,
                'versions' => $formattedVersions,
                'current_version' => $versions->firstWhere('is_current', true)
            ];
        }, 'Formulation versions retrieved successfully', 'Failed to retrieve formulation versions');
    }

    /**
     * Get formulation items with stock calculations.
     */
    public function formulationItems(Formulation $formulation)
    {
        return $this->doDBTransaction(function () use ($formulation) {
            // Get formulation items directly using the formulationItems relationship
            $formulationItems = $formulation->formulationItems()
                ->with(['product', 'unit', 'subunit'])
                ->get();

            $goodReceiveNotes = GoodReceiveNote::query()->with('rawProducts')->get();
            $productions = Production::with('productionItems', 'formulation')->get();

            foreach ($formulationItems as $formulationItem) {
                $formulationItem->total_purchases = $formulationItem->rawProduct->opening_stock ?? 0;
                $formulationItem->main_uom = $formulationItem->unit->short_name ?? '';
                $formulationItem->product_full_name = $formulationItem->rawProduct->title . ' (' . $formulationItem->rawProduct->item_code . ')';
                
                // Calculate total purchases from good receive notes
                foreach ($goodReceiveNotes as $goodReceiveNote) {
                    foreach ($goodReceiveNote->rawProducts as $item) {
                        if ($item->raw_product_id == $formulationItem->raw_product_id) {
                            $formulationItem->total_purchases += $item->received_quantity;
                        }
                    }
                }
                
                $formulationItem->available_stock = $formulationItem->total_purchases;
                $formulationItem->used_stock = 0;
                
                // Calculate used stock from productions
                foreach ($productions as $production) {
                    if ($production->productionItems) {
                        foreach ($production->productionItems as $item) {
                            if ($item->raw_product_id == $formulationItem->raw_product_id) {
                                $usedQuantity = $item->quantity * $production->no_of_quantity;
                                $formulationItem->available_stock -= $usedQuantity;
                                $formulationItem->used_stock += $usedQuantity;
                            }
                        }
                    }
                }
            }
            
            return $formulationItems;
        }, 'Formulation Items retrieved successfully', 'Failed to retrieve formulation items');
    }

    /**
     * API 2: Get detailed cost optimization data for modal
     * GET /api/formulas/formulation/{id}/cost-optimization
     * 
     * This is the MAIN API you need for the modal content
     * 
     * @param int $id - Formulation ID
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCostOptimizationData($id, Request $request)
{
    return $this->doDBTransaction(function () use ($id) {
        // Get formulation basic info
        $formulation = Formulation::select([
            'id', 'formula_name', 'formula_code', 'type', 'created_at'
        ])->findOrFail($id);

        // Get current version
        $currentVersion = FormulationVersion::where('formulation_id', $id)
            ->where('is_current', true)
            ->with(['createdBy:id,name'])
            ->first();

        if (!$currentVersion) {
            throw new \Exception('No current version found for this formulation');
        }

        // Get current version costs
        $currentCosts = VersionCost::where('version_id', $currentVersion->id)->first();

        // Get current version ingredients with materials
        $ingredients = VersionIngredient::where('version_id', $currentVersion->id)
            ->with([
                'rawProduct:id,title,item_code,unit_id,raw_product_category_id',
                'rawProduct.unit:id,name,short_name' // Add unit relationship
            ])
            ->orderBy('id')
            ->get();

        // Calculate optimization data
        $optimizationData = $this->calculateOptimizationForModal($ingredients, $currentCosts);

        // Get next version numbers for different types
        $nextVersions = $this->calculateNextVersionNumbers($formulation);

        // Auto-generate change summary
        $autoChangeSummary = $this->generateOptimizationChangeSummary($optimizationData);

        // Calculate impact analysis
        $impactAnalysis = $this->calculateImpactAnalysis($currentCosts, $optimizationData);

        return [
            // Basic formulation info for modal header
            'formulation' => [
                'id' => $formulation->id,
                'name' => $formulation->formula_name,
                'formula_code' => $formulation->formula_code,
                'type' => $formulation->type,
                'created_at' => $formulation->created_at->format('Y-m-d H:i:s')
            ],
            
            // Current version info
            'current_version' => [
                'id' => $currentVersion->id,
                'version_number' => $currentVersion->version_number,
                'created_at' => $currentVersion->created_at->format('M d, Y'),
                'created_by' => $currentVersion->createdBy ? $currentVersion->createdBy->name : null
            ],
            
            // Cost comparison data
            'cost_comparison' => [
                'current' => [
                    'material_cost' => (float) ($currentCosts->material_cost ?? 0),
                    'labor_cost' => (float) ($currentCosts->labor_cost ?? 0),
                    'overhead_cost' => (float) ($currentCosts->overhead_cost ?? 0),
                    'total_cost' => (float) ($currentCosts->total_cost ?? 0),
                    'cost_per_unit' => (float) ($currentCosts->cost_per_unit ?? 0),
                    'batch_size' => (float) ($currentCosts->batch_size ?? 100),
                    'currency' => $currentCosts->currency ?? 'AED'
                ],
                'optimized' => [
                    'material_cost' => $optimizationData['totals']['optimized_material_cost'],
                    'labor_cost' => (float) ($currentCosts->labor_cost ?? 0), // Same as current
                    'overhead_cost' => (float) ($currentCosts->overhead_cost ?? 0), // Same as current
                    'total_cost' => $optimizationData['totals']['optimized_total_cost'],
                    'cost_per_unit' => $optimizationData['totals']['optimized_cost_per_unit'],
                    'batch_size' => (float) ($currentCosts->batch_size ?? 100),
                    'currency' => $currentCosts->currency ?? 'AED'
                ],
                'difference' => [
                    'material_cost' => $optimizationData['totals']['material_cost_difference'],
                    'total_cost' => $optimizationData['totals']['total_cost_difference'],
                    'cost_per_unit' => $optimizationData['totals']['cost_per_unit_difference'],
                    'percentage' => $optimizationData['totals']['percentage_change']
                ]
            ],
            
            // Detailed ingredients with optimization
            'ingredients_optimization' => $optimizationData['ingredients'],
            
            // Summary statistics
            'optimization_summary' => [
                'total_ingredients' => $ingredients->count(),
                'ingredients_affected' => count($optimizationData['ingredients']),
                'cost_increases' => $optimizationData['summary']['increases'],
                'cost_decreases' => $optimizationData['summary']['decreases'],
                'has_optimization_potential' => count($optimizationData['ingredients']) > 0,
                'recommendation' => $this->getOptimizationRecommendation($optimizationData['totals']['percentage_change'])
            ],
            
            // Version creation options
            'version_options' => [
                'next_versions' => $nextVersions,
                'auto_change_summary' => $autoChangeSummary,
                'can_create_version' => true,
                'can_update_current' => true
            ],
            
            // Impact analysis
            'impact_analysis' => $impactAnalysis
        ];
    }, 'Cost optimization data retrieved successfully', 'Failed to retrieve cost optimization data');
}

   /**
 * Calculate optimization data for modal display
 * 
 * @param \Illuminate\Database\Eloquent\Collection $ingredients
 * @param VersionCost|null $currentCosts
 * @return array
 */
private function calculateOptimizationForModal($ingredients, $currentCosts)
{
    $optimizedIngredients = [];
    $currentMaterialCost = 0;
    $optimizedMaterialCost = 0;
    $increases = 0;
    $decreases = 0;

    foreach ($ingredients as $ingredient) {
        $currentCost = (float) $ingredient->cost;
        
        // Get current valuated price - FIXED: Using correct parameter name
        $currentValuatedPrice = getValuatedUnitPrice($ingredient->raw_product_id, 'opening_price');
        $optimizedCost = $ingredient->quantity * $currentValuatedPrice;
        
        $currentMaterialCost += $currentCost;
        $optimizedMaterialCost += $optimizedCost;
        
        $costDifference = $optimizedCost - $currentCost;
        $percentageChange = $currentCost > 0 ? (($costDifference / $currentCost) * 100) : 0;

        // Only include ingredients with significant changes (> 0.01 threshold)
        if (abs($costDifference) > 0.01) {
            if ($costDifference > 0) $increases++;
            else $decreases++;

            // Get unit information properly
            $unitName = $ingredient->rawProduct && $ingredient->rawProduct->unit 
                ? $ingredient->rawProduct->unit->name 
                : 'Unknown Unit';
            $unitShortName = $ingredient->rawProduct && $ingredient->rawProduct->unit 
                ? $ingredient->rawProduct->unit->short_name 
                : 'Unit';

            $optimizedIngredients[] = [
                'ingredient_id' => $ingredient->id,
                'raw_product_id' => $ingredient->raw_product_id,
                'material_name' => $ingredient->rawProduct->title ?? 'Unknown Material',
                'material_sku' => $ingredient->rawProduct->item_code ?? null,
                'quantity' => (float) $ingredient->quantity,
                'unit' => [
                    'id' => $ingredient->rawProduct->unit_id ?? null,
                    'name' => $unitName,
                    'short_name' => $unitShortName,
                    'display' => $unitShortName
                ],
                'cost_data' => [
                    'current_total_cost' => $currentCost,
                    'current_unit_price' => $ingredient->quantity > 0 ? ($currentCost / $ingredient->quantity) : 0,
                    'optimized_unit_price' => $currentValuatedPrice,
                    'optimized_total_cost' => $optimizedCost,
                    'cost_difference' => $costDifference,
                    'percentage_change' => $percentageChange
                ],
                'display' => [
                    'formatted_quantity' => number_format($ingredient->quantity, 3) . ' ' . $unitShortName,
                    'formatted_current_cost' => number_format($currentCost, 3),
                    'formatted_optimized_cost' => number_format($optimizedCost, 3),
                    'formatted_difference' => ($costDifference >= 0 ? '+' : '') . number_format($costDifference, 3),
                    'formatted_percentage' => ($percentageChange >= 0 ? '+' : '') . number_format($percentageChange, 1) . '%',
                    'change_type' => $costDifference > 0 ? 'increase' : 'decrease',
                    'severity' => abs($percentageChange) > 10 ? 'high' : (abs($percentageChange) > 5 ? 'medium' : 'low')
                ]
            ];
        }
    }

    // Calculate totals
    $batchSize = $currentCosts ? (float) $currentCosts->batch_size : 100;
    $laborCost = $currentCosts ? (float) $currentCosts->labor_cost : 0;
    $overheadCost = $currentCosts ? (float) $currentCosts->overhead_cost : 0;
    
    $currentTotalCost = $currentMaterialCost + $laborCost + $overheadCost;
    $optimizedTotalCost = $optimizedMaterialCost + $laborCost + $overheadCost;
    $totalCostDifference = $optimizedTotalCost - $currentTotalCost;
    $percentageChange = $currentTotalCost > 0 ? (($totalCostDifference / $currentTotalCost) * 100) : 0;

    return [
        'ingredients' => $optimizedIngredients,
        'totals' => [
            'current_material_cost' => $currentMaterialCost,
            'optimized_material_cost' => $optimizedMaterialCost,
            'material_cost_difference' => $optimizedMaterialCost - $currentMaterialCost,
            'current_total_cost' => $currentTotalCost,
            'optimized_total_cost' => $optimizedTotalCost,
            'total_cost_difference' => $totalCostDifference,
            'optimized_cost_per_unit' => $batchSize > 0 ? ($optimizedTotalCost / $batchSize) : 0,
            'cost_per_unit_difference' => $batchSize > 0 ? (($optimizedTotalCost - $currentTotalCost) / $batchSize) : 0,
            'percentage_change' => $percentageChange
        ],
        'summary' => [
            'increases' => $increases,
            'decreases' => $decreases
        ]
    ];
}

 /**
 * Calculate next version numbers based on current version
 * 
 * @param Formulation $formulation
 * @return array
 */
private function calculateNextVersionNumbers($formulation)
{
    // Get current version
    $currentVersion = FormulationVersion::where('formulation_id', $formulation->id)
        ->where('is_current', true)
        ->first();
    
    if (!$currentVersion) {
        // If no current version, start with 1.0.0
        return [
            'patch' => [
                'type' => 'patch',
                'number' => '1.0.1',
                'description' => 'Bug fixes and minor cost adjustments'
            ],
            'minor' => [
                'type' => 'minor',
                'number' => '1.1.0',
                'description' => 'Cost optimizations and ingredient updates'
            ],
            'major' => [
                'type' => 'major',
                'number' => '2.0.0',
                'description' => 'Major formula changes'
            ]
        ];
    }
    
    // Parse current version (e.g., "1.2.3")
    $parts = explode('.', $currentVersion->version_number);
    $major = (int) ($parts[0] ?? 1);
    $minor = (int) ($parts[1] ?? 0);
    $patch = (int) ($parts[2] ?? 0);

    return [
        'patch' => [
            'type' => 'patch',
            'number' => "{$major}.{$minor}." . ($patch + 1),
            'description' => 'Bug fixes and minor cost adjustments'
        ],
        'minor' => [
            'type' => 'minor',
            'number' => "{$major}." . ($minor + 1) . ".0",
            'description' => 'Cost optimizations and ingredient updates'
        ],
        'major' => [
            'type' => 'major',
            'number' => ($major + 1) . ".0.0",
            'description' => 'Major formula changes and restructuring'
        ]
    ];
}


  /**
 * Generate optimization change summary
 * 
 * @param array $optimizationData
 * @return string
 */
private function generateOptimizationChangeSummary($optimizationData)
{
    $ingredientsCount = count($optimizationData['ingredients']);
    $increases = $optimizationData['summary']['increases'];
    $decreases = $optimizationData['summary']['decreases'];
    
    if ($ingredientsCount === 0) {
        return 'No cost changes detected - all ingredients are up to date';
    }
    
    $summary = "Cost optimization for {$ingredientsCount} ingredient(s): ";
    
    if ($increases > 0 && $decreases > 0) {
        $summary .= "{$increases} cost increased, {$decreases} cost decreased";
    } elseif ($increases > 0) {
        $summary .= "{$increases} ingredient(s) cost increased";
    } elseif ($decreases > 0) {
        $summary .= "{$decreases} ingredient(s) cost decreased";
    }
    
    $summary .= " based on current market valuations.";
    
    return $summary;
}

  /**
 * Calculate impact analysis
 * 
 * @param VersionCost|null $currentCosts
 * @param array $optimizationData
 * @return array
 */
private function calculateImpactAnalysis($currentCosts, $optimizationData)
{
    $totalChange = $optimizationData['totals']['total_cost_difference'];
    $percentageChange = $optimizationData['totals']['percentage_change'];
    $currency = $currentCosts->currency ?? 'AED';
    
    return [
        'ingredients_affected' => count($optimizationData['ingredients']),
        'cost_impact' => [
            'amount' => $totalChange,
            'formatted_amount' => number_format(abs($totalChange), 3) . ' ' . $currency,
            'percentage' => $percentageChange,
            'formatted_percentage' => number_format(abs($percentageChange), 1) . '%',
            'type' => $totalChange > 0 ? 'increase' : ($totalChange < 0 ? 'decrease' : 'neutral')
        ],
        'severity' => $this->calculateSeverity(abs($percentageChange)),
        'recommendation' => $this->getOptimizationRecommendation($percentageChange),
        'actions_required' => $this->getRequiredActions(abs($percentageChange)),
        'financial_impact' => [
            'per_batch' => abs($totalChange),
            'formatted_per_batch' => number_format(abs($totalChange), 3) . ' ' . $currency,
            'per_unit' => abs($optimizationData['totals']['cost_per_unit_difference']),
            'formatted_per_unit' => number_format(abs($optimizationData['totals']['cost_per_unit_difference']), 4) . ' ' . $currency
        ]
    ];
}


    /**
 * Calculate severity level
 * 
 * @param float $absPercentageChange
 * @return string
 */
private function calculateSeverity($absPercentageChange)
{
    if ($absPercentageChange > 20) return 'critical';
    if ($absPercentageChange > 15) return 'high';
    if ($absPercentageChange > 10) return 'medium';
    if ($absPercentageChange > 5) return 'low';
    return 'minimal';
}

/**
 * Get required actions based on severity
 * 
 * @param float $absPercentageChange
 * @return array
 */
private function getRequiredActions($absPercentageChange)
{
    $actions = [];
    
    if ($absPercentageChange > 20) {
        $actions = [
            'Immediate management notification required',
            'Review all supplier agreements',
            'Consider alternative materials',
            'Senior approval required before applying',
            'Document reasons for cost change'
        ];
    } elseif ($absPercentageChange > 15) {
        $actions = [
            'Notify department manager',
            'Review supplier pricing',
            'Update cost estimates',
            'Management approval recommended'
        ];
    } elseif ($absPercentageChange > 10) {
        $actions = [
            'Verify current market prices',
            'Update documentation',
            'Standard approval process'
        ];
    } elseif ($absPercentageChange > 5) {
        $actions = [
            'Apply optimization',
            'Monitor future changes',
            'Update cost records'
        ];
    } else {
        $actions = [
            'Apply optimization if needed',
            'Routine cost update'
        ];
    }
    
    return $actions;
}

    /**
     * Optimize formulation costs
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function optimize(Request $request, $id)
    {
        // Validate request data
        $validated = $request->validate([
            'optimization_type' => 'required|in:update_current,create_new_version',
            'version_type' => 'required_if:optimization_type,create_new_version|in:patch,minor,major',
            'change_summary' => 'required_if:optimization_type,create_new_version|string|max:500',
            'change_notes' => 'nullable|string|max:1000'
        ]);

        return $this->doDBTransaction(
            function () use ($validated, $id, $request) {
                if ($validated['optimization_type'] === 'update_current') {
                    return $this->updateCurrentVersionCosts($id, $request);
                } else {
                    return $this->createNewOptimizedVersion($id, $request);
                }
            },
            'Cost optimization completed successfully',
            'Failed to complete cost optimization'
        );
    }

    public function createNewOptimizedVersion($id, Request $request)
    {
        // Validate request
        $validated = $request->validate([
            'version_type' => 'required|in:patch,minor,major',
            'change_summary' => 'nullable|string|max:500',
            'change_notes' => 'nullable|string|max:1000'
        ]);

        return $this->doDBTransaction(function () use ($id, $validated) {
            $formulation = Formulation::findOrFail($id);
            $currentVersion = FormulationVersion::where('formulation_id', $id)
                ->where('is_current', true)
                ->firstOrFail();

            // Calculate next version number using existing method
            $nextVersions = $this->calculateNextVersionNumbers($formulation);
            $nextVersionNumber = $nextVersions[$validated['version_type']]['number'];

            // Set current version to not current
            $currentVersion->update(['is_current' => false]);

            // Create new version
            $newVersion = FormulationVersion::create([
                'formulation_id' => $formulation->id,
                'version_number' => $nextVersionNumber,
                'version_type' => $validated['version_type'],
                'is_current' => true,
                'is_approved' => false, // Needs approval
                'change_summary' => $validated['change_summary'],
                'change_notes' => $validated['change_notes'],
                'created_by' => auth()->id()
            ]);

            $oldIngredients = VersionIngredient::where('version_id', $currentVersion->id)->get();
            $newMaterialCost = 0;

            foreach ($oldIngredients as $oldIngredient) {
                $oldLineCost = (float) $oldIngredient->cost;
                $oldUnitCost = $oldIngredient->quantity > 0 ? ($oldLineCost / $oldIngredient->quantity) : 0;
                
                // Get new valuated price using correct helper function
                $newUnitCost = getValuatedUnitPrice($oldIngredient->raw_product_id, 'opening_price');
                $newLineCost = $oldIngredient->quantity * $newUnitCost;
                $newMaterialCost += $newLineCost;
                
                // Create new ingredient record (copy all data, update cost)
                $newIngredient = VersionIngredient::create([
                    'version_id' => $newVersion->id,
                    'formulation_id' => $formulation->id,
                    'raw_product_id' => $oldIngredient->raw_product_id,
                    'quantity' => $oldIngredient->quantity,
                    'unit_id' => $oldIngredient->unit_id,
                    'subunit_id' => $oldIngredient->subunit_id,
                    'percentage' => $oldIngredient->percentage,
                    'cost' => $newLineCost, // Updated cost
                    'total' => $newLineCost,
                    'is_active' => $oldIngredient->is_active ?? true
                ]);
                
                // Create version change record (if cost changed)
                if (abs($newLineCost - $oldLineCost) > 0.01) {
                    VersionChange::create([
                        'from_version_id' => $currentVersion->id,
                        'to_version_id' => $newVersion->id,
                        'change_type' => 'cost_modified',
                        'material_id' => $oldIngredient->raw_product_id,
                        'old_quantity' => $oldIngredient->quantity,
                        'new_quantity' => $oldIngredient->quantity,
                        'old_unit_cost' => $oldUnitCost,
                        'new_unit_cost' => $newUnitCost,
                        'old_line_cost' => $oldLineCost,
                        'new_line_cost' => $newLineCost,
                        'change_description' => "Cost updated from {$oldLineCost} to {$newLineCost} in new version"
                    ]);
                }
            }

            $oldVersionCost = VersionCost::where('version_id', $currentVersion->id)->first();

            if ($oldVersionCost) {
                $newTotalCost = $newMaterialCost + $oldVersionCost->labor_cost + $oldVersionCost->overhead_cost;
                
                VersionCost::create([
                    'version_id' => $newVersion->id,
                    'formulation_id' => $formulation->id,
                    'material_cost' => $newMaterialCost,
                    'labor_cost' => $oldVersionCost->labor_cost, // Same as old
                    'overhead_cost' => $oldVersionCost->overhead_cost, // Same as old
                    'total_cost' => $newTotalCost,
                    'cost_per_unit' => $oldVersionCost->batch_size > 0 ? ($newTotalCost / $oldVersionCost->batch_size) : 0,
                    'cost_per_kg' => $oldVersionCost->cost_per_kg, // Keep same or recalculate
                    'batch_size' => $oldVersionCost->batch_size,
                    'currency' => $oldVersionCost->currency,
                    'calculated_at' => now()
                ]);
            }

            return [
                'message' => 'New optimized version created successfully',
                'new_version' => [
                    'id' => $newVersion->id,
                    'version_number' => $newVersion->version_number,
                    'version_type' => $newVersion->version_type,
                    'change_summary' => $newVersion->change_summary
                ],
                'cost_summary' => [
                    'new_material_cost' => $newMaterialCost,
                    'total_ingredients' => $oldIngredients->count(),
                    'updated_ingredients' => $oldIngredients->filter(function($ingredient) use ($newMaterialCost) {
                        $newUnitCost = getValuatedUnitPrice($ingredient->raw_product_id, 'opening_price');
                        $newLineCost = $ingredient->quantity * $newUnitCost;
                        return abs($newLineCost - (float)$ingredient->cost) > 0.01;
                    })->count()
                ]
            ];
        }, 'New optimized version created successfully', 'Failed to create new optimized version');
    }

    /**
     * Update current version costs with optimized pricing
     *
     * @param int $id
     * @param Request $request
     * @return array
     */
    public function updateCurrentVersionCosts($id, Request $request)
    {
        // Validate request
        $validated = $request->validate([
            'change_notes' => 'nullable|string|max:1000'
        ]);
            // Get formulation and current version
            $formulation = Formulation::findOrFail($id);
            $currentVersion = FormulationVersion::where('formulation_id', $id)
                ->where('is_current', true)
                ->firstOrFail();

            // Get all ingredients that need cost optimization
            $ingredients = VersionIngredient::where('version_id', $currentVersion->id)
                ->with(['rawProduct:id,title,item_code'])
                ->get();

            $updatedCount = 0;
            $totalSavings = 0;
            $changeDescriptions = [];

            foreach ($ingredients as $ingredient) {
                $oldLineCost = $ingredient->cost;
                $oldUnitCost = $ingredient->quantity > 0 ? ($oldLineCost / $ingredient->quantity) : 0;
                
                // Get new valuated price using the helper function
                $newUnitCost = getValuatedUnitPrice($ingredient->raw_product_id, 'opening_price');
                $newLineCost = $ingredient->quantity * $newUnitCost;
                
                // Only update if there's significant difference (> 0.01)
                if (abs($newLineCost - $oldLineCost) > 0.01) {
                    // Update ingredient cost
                    $ingredient->update(['cost' => $newLineCost]);
                    
                    // Create version change record
                    VersionChange::create([
                        'from_version_id' => $currentVersion->id,
                        'to_version_id' => $currentVersion->id, // Same version for current update
                        'change_type' => 'cost_modified',
                        'material_id' => $ingredient->raw_product_id,
                        'old_quantity' => $ingredient->quantity,
                        'new_quantity' => $ingredient->quantity, // Same quantity
                        'old_unit_cost' => $oldUnitCost,
                        'new_unit_cost' => $newUnitCost,
                        'old_line_cost' => $oldLineCost,
                        'new_line_cost' => $newLineCost,
                        'change_description' => "Cost updated from {$oldLineCost} to {$newLineCost} based on valuated pricing"
                    ]);
                    
                    $updatedCount++;
                    $savings = $oldLineCost - $newLineCost;
                    $totalSavings += $savings;
                    
                    $materialName = $ingredient->rawProduct->title ?? 'Unknown Material';
                    $changeDescriptions[] = "{$materialName}: " . ($savings > 0 ? "saved " . number_format($savings, 2) : "increased by " . number_format(abs($savings), 2));
                }
            }

            // Recalculate material cost
            $newMaterialCost = VersionIngredient::where('version_id', $currentVersion->id)
                ->sum('cost');

            // Update version costs
            $versionCost = VersionCost::where('version_id', $currentVersion->id)->first();
            if ($versionCost) {
                $newTotalCost = $newMaterialCost + $versionCost->labor_cost + $versionCost->overhead_cost;
                
                $versionCost->update([
                    'material_cost' => $newMaterialCost,
                    'total_cost' => $newTotalCost,
                    'cost_per_unit' => $versionCost->batch_size > 0 ? ($newTotalCost / $versionCost->batch_size) : 0,
                    'calculated_at' => now()
                ]);
            }

            // Generate change summary
            $changeSummary = $this->generateChangeSummary($updatedCount, $totalSavings, $changeDescriptions);

            // Update version with change summary and notes
            $currentVersion->update([
                'change_summary' => $changeSummary,
                'change_notes' => $validated['change_notes'] ?? null
            ]);

        return [
            'message' => 'Current version costs updated successfully',
            'updated_ingredients' => $updatedCount,
            'total_savings' => $totalSavings,
            'new_material_cost' => $newMaterialCost,
            'change_summary' => $changeSummary
        ];
    }

    /**
     * Generate change summary for cost optimization
     *
     * @param int $updatedCount
     * @param float $totalSavings
     * @param array $changeDescriptions
     * @return string
     */
    private function generateChangeSummary($updatedCount, $totalSavings, $changeDescriptions)
    {
        if ($updatedCount === 0) {
            return 'No cost changes required - all ingredients already optimized';
        }

        $summary = "Cost optimization: {$updatedCount} ingredient" . ($updatedCount > 1 ? 's' : '') . " updated";
        
        if ($totalSavings > 0) {
            $summary .= ", total savings: " . number_format($totalSavings, 2);
        } elseif ($totalSavings < 0) {
            $summary .= ", total increase: " . number_format(abs($totalSavings), 2);
        }

        // Add top 3 changes if available
        if (count($changeDescriptions) > 0) {
            $topChanges = array_slice($changeDescriptions, 0, 3);
            $summary .= ". Key changes: " . implode('; ', $topChanges);
            
            if (count($changeDescriptions) > 3) {
                $summary .= " and " . (count($changeDescriptions) - 3) . " more";
            }
        }

        return $summary;
    }

    /**
     * Validate formulation version number
     * POST /api/formulas/formulations/validate-version
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateVersion(Request $request)
    {
        $request->validate([
            'formula_id' => 'required|exists:formulations,id',
            'version' => 'required|string|max:50'
        ]);

        return $this->doDBTransaction(function () use ($request) {
            $formulation = Formulation::findOrFail($request->formula_id);
            
            // Check if version already exists for this formulation
            $existingVersion = FormulationVersion::where('formulation_id', $request->formula_id)
                ->where('version_number', $request->version)
                ->exists();

            return [
                'is_valid' => !$existingVersion,
                'message' => $existingVersion ? 'Version already exists for this formulation' : 'Version is available',
                'formulation' => [
                    'id' => $formulation->id,
                    'name' => $formulation->formula_name,
                    'code' => $formulation->formula_code
                ]
            ];
        }, 'Version validation completed successfully', 'Failed to validate version');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function edit($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $formulation = Formulation::with([
                'category:id,name',
                'colorCode:id,name,code',
                'versions' => function($query) {
                    $query->orderBy('created_at', 'desc')
                          ->with('createdBy:id,name')
                          ->limit(10); // Limit to recent versions
                },
                'approvedBy:id,name,email',
                'creator:id,name,email',
                'updater:id,name,email',
                'attachments'
            ])->findOrFail($id);

            // Get current version using is_current column (same as show method)
            $currentVersion = FormulationVersion::where('formulation_id', $id)
                ->where('is_current', true)
                ->with([
                    'ingredients' => function($query) {
                        $query->with([
                            'rawProduct:id,title,item_code,unit_id',
                            'rawProduct.unit:id,name,short_name',
                            'unit:id,name,short_name',
                            'subunit:id,name,short_name'
                        ]);
                    },
                    'cost',
                    'createdBy:id,name',
                    'approvedBy:id,name'
                ])
                ->first();

            // Format the response data
            $ingredients = [];
            $versionCost = null;

            if ($currentVersion) {
                // Format ingredients
                foreach ($currentVersion->ingredients as $ingredient) {
                    $ingredients[] = [
                        'id' => $ingredient->id,
                        'raw_product_id' => $ingredient->raw_product_id,
                        'raw_product' => [
                            'id' => $ingredient->rawProduct->id,
                            'title' => $ingredient->rawProduct->title,
                            'item_code' => $ingredient->rawProduct->item_code,
                            'unit_id' => $ingredient->rawProduct->unit_id,
                            'unit' => $ingredient->rawProduct->unit ? [
                                'id' => $ingredient->rawProduct->unit->id,
                                'name' => $ingredient->rawProduct->unit->name,
                                'symbol' => $ingredient->rawProduct->unit->short_name
                            ] : null
                        ],
                        'quantity' => (float) $ingredient->quantity,
                        'unit_id' => $ingredient->unit_id,
                        'unit' => $ingredient->unit ? [
                            'id' => $ingredient->unit->id,
                            'name' => $ingredient->unit->name,
                            'symbol' => $ingredient->unit->short_name
                        ] : null,
                        'subunit_id' => $ingredient->subunit_id,
                        'subunit' => $ingredient->subunit ? [
                            'id' => $ingredient->subunit->id,
                            'name' => $ingredient->subunit->name,
                            'symbol' => $ingredient->subunit->short_name
                        ] : null,
                        'percentage' => $ingredient->percentage ? (float) $ingredient->percentage : null,
                        'cost' => (float) $ingredient->cost,
                        'total' => (float) $ingredient->total,
                        'is_active' => $ingredient->is_active ?? true,
                        'processing_notes' => null
                    ];
                }

                // Format version cost
                if ($currentVersion->cost) {
                    $versionCost = [
                        'id' => $currentVersion->cost->id,
                        'material_cost' => (float) $currentVersion->cost->material_cost,
                        'labor_cost' => (float) $currentVersion->cost->labor_cost,
                        'overhead_cost' => (float) $currentVersion->cost->overhead_cost,
                        'total_cost' => (float) $currentVersion->cost->total_cost,
                        'cost_per_unit' => (float) $currentVersion->cost->cost_per_unit,
                        'cost_per_kg' => (float) $currentVersion->cost->cost_per_kg,
                        'batch_size' => (float) $currentVersion->cost->batch_size,
                        'currency' => $currentVersion->cost->currency,
                        'calculated_at' => $currentVersion->cost->calculated_at ? $currentVersion->cost->calculated_at->format('Y-m-d H:i:s') : null
                    ];
                }
            }

            // Format versions history
            $versionsHistory = $formulation->versions->map(function($version) {
                return [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'version_type' => $version->version_type,
                    'is_current' => $version->is_current,
                    'is_approved' => $version->is_approved,
                    'change_summary' => $version->change_summary,
                    'change_notes' => $version->change_notes,
                    'created_at' => $version->created_at->format('Y-m-d H:i:s'),
                    'created_by' => $version->createdBy ? $version->createdBy->name : null,
                    'approved_at' => $version->approved_at ? $version->approved_at->format('Y-m-d H:i:s') : null
                ];
            });

            return [
                'formulation' => [
                    'id' => $formulation->id,
                    'formula_name' => $formulation->formula_name,
                    'formula_code' => $formulation->formula_code,
                    'category_id' => $formulation->category_id,
                    'category' => $formulation->category ? [
                        'id' => $formulation->category->id,
                        'name' => $formulation->category->name
                    ] : null,
                    'color_code_id' => $formulation->color_code_id,
                    'color_code' => $formulation->colorCode ? [
                        'id' => $formulation->colorCode->id,
                        'name' => $formulation->colorCode->name,
                        'code' => $formulation->colorCode->code
                    ] : null,
                    'base_color' => $formulation->base_color,
                    'type' => $formulation->type,
                    'description' => $formulation->description,
                    'status' => $formulation->status,
                    'current_state' => $formulation->current_state,
                    'is_active' => $formulation->is_active,
                    'approved_by_id' => $formulation->approved_by_id,
                    'approved_by' => $formulation->approvedBy ? [
                        'id' => $formulation->approvedBy->id,
                        'name' => $formulation->approvedBy->name,
                        'email' => $formulation->approvedBy->email
                    ] : null,
                    'approved_at' => $formulation->approved_at ? $formulation->approved_at->format('Y-m-d H:i:s') : null,
                    'created_at' => $formulation->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $formulation->updated_at->format('Y-m-d H:i:s'),
                    'created_by' => $formulation->creator ? [
                        'id' => $formulation->creator->id,
                        'name' => $formulation->creator->name,
                        'email' => $formulation->creator->email
                    ] : null,
                    'updated_by' => $formulation->updater ? [
                        'id' => $formulation->updater->id,
                        'name' => $formulation->updater->name,
                        'email' => $formulation->updater->email
                    ] : null
                ],
                'current_version' => $currentVersion ? [
                    'id' => $currentVersion->id,
                    'version_number' => $currentVersion->version_number,
                    'version_type' => $currentVersion->version_type,
                    'is_current' => $currentVersion->is_current,
                    'is_approved' => $currentVersion->is_approved,
                    'change_summary' => $currentVersion->change_summary,
                    'change_notes' => $currentVersion->change_notes,
                    'created_at' => $currentVersion->created_at->format('Y-m-d H:i:s'),
                    'created_by' => $currentVersion->createdBy ? $currentVersion->createdBy->name : null,
                    'approved_at' => $currentVersion->approved_at ? $currentVersion->approved_at->format('Y-m-d H:i:s') : null
                ] : null,
                'ingredients' => $ingredients,
                'version_cost' => $versionCost,
                'versions_history' => $versionsHistory,
                'attachments' => $formulation->attachments->map(function($attachment) {
                    return [
                        'id' => $attachment->id,
                        'file_name' => $attachment->file_name,
                        'file_path' => $attachment->file_path,
                        'file_size' => $attachment->file_size,
                        'mime_type' => $attachment->mime_type,
                        'created_at' => $attachment->created_at->format('Y-m-d H:i:s')
                    ];
                })
            ];
        }, 'Formulation retrieved successfully for editing', 'Failed to retrieve formulation for editing');
    }

    /**
     * Get formulation data for printing
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFormulationForPrint(Request $request)
    {
        // Validate the request
        $request->validate([
            'formulation_id' => 'required|integer|exists:formulations,id'
        ]);

        try {
            // Get basic formulation data
            $formulation = Formulation::findOrFail($request->formulation_id);
            
            // Get related data separately to avoid eager loading issues
            $category = ProductCategory::find($formulation->category_id);
            $colorCode = ColorCode::find($formulation->color_code_id);
            $creator = User::find($formulation->created_by);
            $approver = User::find($formulation->approved_by_id);
            
            // Get current version
            $currentVersion = FormulationVersion::where('formulation_id', $formulation->id)
                ->where('is_current', true)
                ->first();
            
            if (!$currentVersion) {
                return response()->json([
                    'success' => false,
                    'message' => 'No current version found for this formulation'
                ], 404);
            }
            
            // Get ingredients for current version
            $versionIngredients = VersionIngredient::where('version_id', $currentVersion->id)->get();
            
            // Get cost data
            $versionCost = VersionCost::where('version_id', $currentVersion->id)->first();
            
            // Calculate totals and format ingredients
            $totalMaterialCost = 0;
            $ingredients = [];
            
            foreach ($versionIngredients as $ingredient) {
                $totalMaterialCost += $ingredient->total;
                
                // Get raw product, unit, and subunit data
                $rawProduct = RawProduct::find($ingredient->raw_product_id);
                $unit = Unit::find($ingredient->unit_id);
                $subunit = Unit::find($ingredient->subunit_id);
                
                $ingredients[] = [
                    'id' => $ingredient->id,
                    'raw_product_id' => $ingredient->raw_product_id,
                    'raw_product_name' => $rawProduct->title ?? 'Unknown',
                    'raw_product_code' => $rawProduct->code ?? '',
                    'quantity' => $ingredient->quantity,
                    'unit' => $unit->name ?? '',
                    'subunit' => $subunit->name ?? '',
                    'cost' => $ingredient->cost,
                    'total' => $ingredient->total,
                    'percentage' => $ingredient->percentage
                ];
            }
            
            // Calculate costs
            $laborCost = $versionCost->labor_cost ?? 0;
            $overheadCost = $versionCost->overhead_cost ?? 0;
            $totalCost = $totalMaterialCost + $laborCost + $overheadCost;
            $batchSize = $versionCost->batch_size ?? 0;
            $costPerUnit = $batchSize > 0 ? $totalCost / $batchSize : 0;
            
            // Format data for printing
            $response = [
                'formulation' => [
                    'id' => $formulation->id,
                    'code' => $formulation->formula_code,
                    'name' => $formulation->formula_name,
                    'category' => $category->name ?? 'Uncategorized',
                    'type' => $formulation->type,
                    'base_color' => $formulation->base_color,
                    'color_code' => $colorCode->code ?? '',
                    'color_name' => $colorCode->name ?? '',
                    'version' => $currentVersion->version_number,
                    'lab_reference' => $formulation->lab_reference,
                    'status' => $formulation->status,
                    'current_state' => $formulation->current_state,
                    'created_by' => $creator->name ?? 'Unknown',
                    'created_at' => $formulation->created_at->format('Y-m-d H:i:s'),
                    'approved_by' => $approver->name ?? 'Not Approved',
                    'approved_at' => $formulation->approved_at ? $formulation->approved_at->format('Y-m-d H:i:s') : 'Not Approved',
                ],
                'ingredients' => $ingredients,
                'costs' => [
                    'material_cost' => $totalMaterialCost,
                    'labor_cost' => $laborCost,
                    'overhead_cost' => $overheadCost,
                    'total_cost' => $totalCost,
                    'batch_size' => $batchSize,
                    'cost_per_unit' => $costPerUnit,
                    'currency' => $versionCost->currency ?? 'AED',
                ],
                'print_date' => now()->format('Y-m-d H:i:s'),
                'printed_by' => auth()->user()->name ?? 'System'
            ];
            
            return response()->json([
                'success' => true,
                'message' => 'Formulation print data retrieved successfully',
                'data' => $response
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve formulation print data',
                'data' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update formulation and its current version
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        // Validate the request
        $validated = $request->validate([
            'code' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'category_id' => 'required|integer|exists:product_categories,id',
            'type' => 'required|in:formula,recipe',
            'base_color' => 'nullable|string|max:255',

            'batch_size' => 'required|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
            'currency' => 'required|string|max:10',
            'lab_reference' => 'nullable|string|max:255',
            'labor_cost' => 'required|numeric|min:0',
            'overhead_cost' => 'required|numeric|min:0',
            'status' => 'required|in:active,inactive,draft',
            'version' => 'required|string|max:50',
            'raw_products' => 'required|array|min:1',
            'raw_products.*.raw_product_id' => 'required|integer|exists:raw_products,id',
            'raw_products.*.quantity' => 'required|numeric|min:0',
            'raw_products.*.unit_id' => 'required|integer|exists:units,id',
            'raw_products.*.subunit_id' => 'nullable|integer|exists:units,id',
            'raw_products.*.percentage' => 'nullable|numeric|min:0|max:100'
        ]);

        return $this->doDBTransaction(function () use ($id, $validated) {
            $formulation = Formulation::findOrFail($id);
            $currentVersion = FormulationVersion::where('formulation_id', $id)
                ->where('is_current', true)
                ->firstOrFail();

            // Handle color_code_id mapping from base_color
            $colorCodeId = null;
            if ($validated['base_color']) {
                // Try to find color code by code field first, then by name (case-insensitive)
                $colorCodeQuery = ColorCode::query()->active();
                
                // Search by code field first (exact match), then by name (partial match)
                $colorCode = $colorCodeQuery->where(function($query) use ($validated) {
                    $query->where('code', $validated['base_color'])
                          ->orWhere('name', 'LIKE', '%' . $validated['base_color'] . '%')
                          ->orWhere('name', 'LIKE', $validated['base_color']);
                })->first();
                
                $colorCodeId = $colorCode ? $colorCode->id : null;
            }

            // Prepare update data
            $updateData = [
                'formula_code' => $validated['code'],
                'formula_name' => $validated['name'],
                'category_id' => $validated['category_id'],
                'type' => $validated['type'],
                'base_color' => $validated['base_color'],
                'color_code_id' => $colorCodeId,
                'lab_reference' => $validated['lab_reference'],
                'status' => $validated['status'],
                'updated_by' => auth()->id(),
            ];
            
            // Update formulation basic data
            $formulation->update($updateData);

            // Update current version
            $currentVersion->update([
                'version_number' => $validated['version'],
                'updated_by' => auth()->id()
            ]);

            // Calculate material cost from ingredients
            $materialCost = 0;
            foreach ($validated['raw_products'] as $ingredient) {
                $unitCost = getValuatedUnitPrice($ingredient['raw_product_id'], 'opening_price');
                $lineCost = $ingredient['quantity'] * $unitCost;
                $materialCost += $lineCost;
            }

            // Update or create version cost
            $totalCost = $materialCost + $validated['labor_cost'] + $validated['overhead_cost'];
            $costPerUnit = $validated['batch_size'] > 0 ? ($totalCost / $validated['batch_size']) : 0;

            VersionCost::updateOrCreate(
                ['version_id' => $currentVersion->id],
                [
                    'formulation_id' => $formulation->id,
                    'material_cost' => $materialCost,
                    'labor_cost' => $validated['labor_cost'],
                    'overhead_cost' => $validated['overhead_cost'],
                    'total_cost' => $totalCost,
                    'cost_per_unit' => $validated['cost_per_unit'] ?? $costPerUnit,
                    'batch_size' => $validated['batch_size'],
                    'currency' => $validated['currency'],
                    'calculated_at' => now()
                ]
            );

            // Delete existing ingredients for current version
            VersionIngredient::where('version_id', $currentVersion->id)->delete();

            // Create new ingredients
            foreach ($validated['raw_products'] as $ingredient) {
                $unitCost = getValuatedUnitPrice($ingredient['raw_product_id'], 'opening_price');
                $lineCost = $ingredient['quantity'] * $unitCost;

                VersionIngredient::create([
                    'version_id' => $currentVersion->id,
                    'formulation_id' => $formulation->id,
                    'raw_product_id' => $ingredient['raw_product_id'],
                    'quantity' => $ingredient['quantity'],
                    'unit_id' => $ingredient['unit_id'],
                    'subunit_id' => $ingredient['subunit_id'] ?? null,
                    'percentage' => $ingredient['percentage'] ?? null,
                    'cost' => $lineCost,
                    'total' => $lineCost,
                    'is_active' => true
                ]);
            }

            return [
                'message' => 'Formulation updated successfully',
                'formulation' => [
                    'id' => $formulation->id,
                    'code' => $formulation->formula_code,
                    'name' => $formulation->formula_name,
                    'category_id' => $formulation->category_id,
                    'type' => $formulation->type,
                    'status' => $formulation->status,
                    'version' => $currentVersion->version_number,
                    'updated_at' => $formulation->updated_at->format('Y-m-d H:i:s')
                ],
                'cost_summary' => [
                    'material_cost' => $materialCost,
                    'labor_cost' => $validated['labor_cost'],
                    'overhead_cost' => $validated['overhead_cost'],
                    'total_cost' => $totalCost,
                    'cost_per_unit' => $validated['cost_per_unit'] ?? $costPerUnit,
                    'batch_size' => $validated['batch_size'],
                    'currency' => $validated['currency']
                ],
                'ingredients_count' => count($validated['raw_products'])
            ];
        }, 'Formulation updated successfully', 'Failed to update formulation');
    }

    /**
     * Archive a formulation
     */
    public function archive(Request $request, $id)
    {
        return $this->doDBTransaction(function () use ($request, $id) {
            $validated = $request->validate([
                'archive_reason' => 'required|string|max:255',
                'archive_notes' => 'nullable|string|max:1000'
            ]);

            $formulation = Formulation::findOrFail($id);

            // Check if already archived
            if ($formulation->status === 'archived') {
                return $this->sendError('Formulation is already archived', [], 400);
            }

            // Update formulation with archive data
            $formulation->update([
                'status' => 'archived',
                'archive_reason' => $validated['archive_reason'],
                'archive_notes' => $validated['archive_notes'] ?? null,
                'archived_at' => now()
            ]);

            return [
                'message' => 'Formulation archived successfully',
                'formulation' => [
                    'id' => $formulation->id,
                    'code' => $formulation->formula_code,
                    'name' => $formulation->formula_name,
                    'status' => $formulation->status,
                    'archive_reason' => $formulation->archive_reason,
                    'archive_notes' => $formulation->archive_notes,
                    'archived_at' => $formulation->archived_at->format('Y-m-d H:i:s')
                ]
            ];
        }, 'Formulation archived successfully', 'Failed to archive formulation');
    }

    /**
     * Get all archived formulations
     */
    public function getArchivedFormulations()
    {
        return $this->doDBTransaction(function () {
            return Formulation::with([
                'category',
                'colorCode',
                'currentVersion.ingredients.rawProduct',
                'currentVersion.ingredients.unit',
                'currentVersion.ingredients.subunit',
                'versionCosts' => function($query) {
                    $query->latest();
                },
                'approvedBy:id,name,email',
                'creator:id,name,email',
                'updater:id,name,email'
            ])
            ->active()
            ->where('status', 'archived')
            ->orderBy('archived_at', 'desc')
            ->get()
            ->map(function ($formulation) {
                return [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'type' => $formulation->type,
                    'status' => $formulation->status,
                    'archive_reason' => $formulation->archive_reason,
                    'archive_notes' => $formulation->archive_notes,
                    'archived_at' => $formulation->archived_at ? \Carbon\Carbon::parse($formulation->archived_at)->format('Y-m-d H:i:s') : null,
                    'created_at' => \Carbon\Carbon::parse($formulation->created_at)->format('Y-m-d H:i:s'),
                    'updated_at' => \Carbon\Carbon::parse($formulation->updated_at)->format('Y-m-d H:i:s'),
                    'category' => $formulation->category ? [
                        'id' => $formulation->category->id,
                        'name' => $formulation->category->name
                    ] : null,
                    'color_code' => $formulation->colorCode ? [
                        'id' => $formulation->colorCode->id,
                        'name' => $formulation->colorCode->name,
                        'code' => $formulation->colorCode->code
                    ] : null,
                    'creator' => $formulation->creator ? [
                        'id' => $formulation->creator->id,
                        'name' => $formulation->creator->name,
                        'email' => $formulation->creator->email
                    ] : null,
                    'approved_by' => $formulation->approvedBy ? [
                        'id' => $formulation->approvedBy->id,
                        'name' => $formulation->approvedBy->name,
                        'email' => $formulation->approvedBy->email
                    ] : null,
                    'current_version' => $formulation->currentVersion ? [
                        'id' => $formulation->currentVersion->id,
                        'version_number' => $formulation->currentVersion->version_number,
                        'version_type' => $formulation->currentVersion->version_type,
                        'is_approved' => $formulation->currentVersion->is_approved,
                        'change_summary' => $formulation->currentVersion->change_summary
                    ] : null
                ];
            });
        }, 'Archived formulations retrieved successfully', 'Failed to retrieve archived formulations');
    }

    /**
     * Get specific archived formulation
     */
    public function getArchivedFormulation($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $formulation = Formulation::with([
                'category',
                'colorCode',
                'versions' => function($query) {
                    $query->orderBy('created_at', 'desc');
                },
                'currentVersion.ingredients.rawProduct',
                'currentVersion.ingredients.unit',
                'currentVersion.ingredients.subunit',
                'versionCosts' => function($query) {
                    $query->latest();
                },
                'approvedBy:id,name,email',
                'creator:id,name,email',
                'updater:id,name,email',
                'attachments'
            ])
            ->active()
            ->where('status', 'archived')
            ->findOrFail($id);

            // Get current version details
            $currentVersion = $formulation->currentVersion;
            $ingredients = [];
            $versionCost = null;

            if ($currentVersion) {
                // Get version ingredients
                $ingredients = VersionIngredient::select([
                    'id', 'version_id', 'formulation_id', 'raw_product_id', 
                    'quantity', 'unit_id', 'subunit_id', 'percentage', 'cost', 'total'
                ])
                ->where('version_id', $currentVersion->id)
                ->with([
                    'rawProduct:id,title,item_code,unit_id,raw_product_category_id,is_active',
                    'rawProduct.rawProductCategory:id,name',
                    'unit:id,name,short_name'
                ])
                ->orderBy('percentage', 'desc')
                ->get()
                ->map(function ($ingredient) {
                    return [
                        'id' => $ingredient->id,
                        'raw_product_id' => $ingredient->raw_product_id,
                        'quantity' => (float) $ingredient->quantity,
                        'unit_id' => $ingredient->unit_id,
                        'subunit_id' => $ingredient->subunit_id,
                        'percentage' => (float) $ingredient->percentage,
                        'cost' => (float) $ingredient->cost,
                        'total' => (float) $ingredient->total,
                        'raw_product' => $ingredient->rawProduct ? [
                            'id' => $ingredient->rawProduct->id,
                            'title' => $ingredient->rawProduct->title,
                            'item_code' => $ingredient->rawProduct->item_code,
                            'category' => $ingredient->rawProduct->rawProductCategory ? [
                                'id' => $ingredient->rawProduct->rawProductCategory->id,
                                'name' => $ingredient->rawProduct->rawProductCategory->name
                            ] : null
                        ] : null,
                        'unit' => $ingredient->unit ? [
                            'id' => $ingredient->unit->id,
                            'name' => $ingredient->unit->name,
                            'short_name' => $ingredient->unit->short_name
                        ] : null
                    ];
                });

                // Get version cost
                $versionCostData = VersionCost::where('version_id', $currentVersion->id)->first();
                if ($versionCostData) {
                    $versionCost = [
                        'id' => $versionCostData->id,
                        'material_cost' => (float) $versionCostData->material_cost,
                        'labor_cost' => (float) $versionCostData->labor_cost,
                        'overhead_cost' => (float) $versionCostData->overhead_cost,
                        'total_cost' => (float) $versionCostData->total_cost,
                        'cost_per_unit' => (float) $versionCostData->cost_per_unit,
                        'cost_per_kg' => (float) $versionCostData->cost_per_kg,
                        'batch_size' => (float) $versionCostData->batch_size,
                        'currency' => $versionCostData->currency,
                        'calculated_at' => $versionCostData->calculated_at ? $versionCostData->calculated_at->format('Y-m-d H:i:s') : null
                    ];
                }
            }

            return [
                'formulation' => [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'type' => $formulation->type,
                    'status' => $formulation->status,
                    'archive_reason' => $formulation->archive_reason,
                    'archive_notes' => $formulation->archive_notes,
                    'archived_at' => $formulation->archived_at ? \Carbon\Carbon::parse($formulation->archived_at)->format('Y-m-d H:i:s') : null,
                    'created_at' => \Carbon\Carbon::parse($formulation->created_at)->format('Y-m-d H:i:s'),
                    'updated_at' => \Carbon\Carbon::parse($formulation->updated_at)->format('Y-m-d H:i:s'),
                    'category' => $formulation->category ? [
                        'id' => $formulation->category->id,
                        'name' => $formulation->category->name
                    ] : null,
                    'color_code' => $formulation->colorCode ? [
                        'id' => $formulation->colorCode->id,
                        'name' => $formulation->colorCode->name,
                        'code' => $formulation->colorCode->code
                    ] : null,
                    'creator' => $formulation->creator ? [
                        'id' => $formulation->creator->id,
                        'name' => $formulation->creator->name,
                        'email' => $formulation->creator->email
                    ] : null,
                    'approved_by' => $formulation->approvedBy ? [
                        'id' => $formulation->approvedBy->id,
                        'name' => $formulation->approvedBy->name,
                        'email' => $formulation->approvedBy->email
                    ] : null
                ],
                'current_version' => $currentVersion ? [
                    'id' => $currentVersion->id,
                    'version_number' => $currentVersion->version_number,
                    'version_type' => $currentVersion->version_type,
                    'is_current' => $currentVersion->is_current,
                    'is_approved' => $currentVersion->is_approved,
                    'change_summary' => $currentVersion->change_summary,
                    'change_notes' => $currentVersion->change_notes,
                    'created_at' => $currentVersion->created_at->format('Y-m-d H:i:s'),
                    'created_by' => $currentVersion->createdBy ? $currentVersion->createdBy->name : null,
                    'approved_at' => $currentVersion->approved_at ? $currentVersion->approved_at->format('Y-m-d H:i:s') : null
                ] : null,
                'ingredients' => $ingredients,
                'version_cost' => $versionCost,
                'attachments' => $formulation->attachments->map(function($attachment) {
                    return [
                        'id' => $attachment->id,
                        'file_name' => $attachment->file_name,
                        'file_path' => $attachment->file_path,
                        'file_size' => $attachment->file_size,
                        'mime_type' => $attachment->mime_type,
                        'uploaded_at' => $attachment->created_at->format('Y-m-d H:i:s')
                    ];
                })
            ];
        }, 'Archived formulation retrieved successfully', 'Failed to retrieve archived formulation');
    }

    /**
     * Restore archived formulations
     */
    public function restoreFormulations(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $validated = $request->validate([
                'formula_ids' => 'required|array|min:1',
                'formula_ids.*' => 'required|integer|exists:formulations,id',
            ]);

            $formulations = Formulation::whereIn('id', $validated['formula_ids'])
                ->where('status', 'archived')
                ->get();

            if ($formulations->isEmpty()) {
                return $this->sendError('No archived formulations found with the provided IDs', [], 404);
            }

            $restoredCount = 0;
            $restoredFormulations = [];

            foreach ($formulations as $formulation) {
                $formulation->update([
                    'status' => 'active',
                    'archive_reason' => null,
                    'archive_notes' => null,
                    'archived_at' => null
                ]);

                $restoredFormulations[] = [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'status' => $formulation->status,
                ];

                $restoredCount++;
            }

            return [
                'message' => "{$restoredCount} formulation(s) restored successfully",
                'restored_count' => $restoredCount,
                'formulations' => $restoredFormulations
            ];
        }, 'Formulations restored successfully', 'Failed to restore formulations');
    }

    /**
     * Permanently delete formulations
     */
    public function permanentDelete(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $validated = $request->validate([
                'formula_ids' => 'required|array|min:1',
                'formula_ids.*' => 'required|integer|exists:formulations,id',
                'deletion_reason' => 'required|string|max:255',
                'confirm_deletion' => 'required|boolean|accepted'
            ]);

            $formulations = Formulation::whereIn('id', $validated['formula_ids'])
                ->where('status', 'archived')
                ->get();

            if ($formulations->isEmpty()) {
                return $this->sendError('No archived formulations found with the provided IDs', [], 404);
            }

            $deletedCount = 0;
            $deletedFormulations = [];

            foreach ($formulations as $formulation) {
                // Store formulation info before deletion
                $deletedFormulations[] = [
                    'id' => $formulation->id,
                    'formula_code' => $formulation->formula_code,
                    'formula_name' => $formulation->formula_name,
                    'deletion_reason' => $validated['deletion_reason']
                ];

                // Delete related data first
                // Delete version ingredients
                foreach ($formulation->versions as $version) {
                    VersionIngredient::where('version_id', $version->id)->delete();
                    VersionCost::where('version_id', $version->id)->delete();
                    VersionChange::where('from_version_id', $version->id)
                        ->orWhere('to_version_id', $version->id)
                        ->delete();
                }

                // Delete versions
                $formulation->versions()->delete();

                // Delete attachments (files should be handled separately if needed)
                $formulation->attachments()->delete();

                // Finally delete the formulation
                $formulation->delete();

                $deletedCount++;
            }

            return [
                'message' => "{$deletedCount} formulation(s) permanently deleted",
                'deleted_count' => $deletedCount,
                'formulations' => $deletedFormulations
            ];
        }, 'Formulations permanently deleted successfully', 'Failed to permanently delete formulations');
    }

    /**
     * Get active (non-archived) formulas for Select2 dropdown
     */
    public function getActiveFormulas()
    {
        return $this->doDBTransaction(function () {
            return Formulation::active()
                ->where('status', '!=', 'archived')
                ->select('id', 'formula_name', 'base_color', 'category_id')
                ->with(['category:id,name'])
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($formula) {
                    return [
                        'id' => $formula->id,
                        'text' => $formula->formula_name . ($formula->base_color ? ' (' . $formula->base_color . ')' : ''),
                        'formula_name' => $formula->formula_name,
                        'base_color' => $formula->base_color,
                        'category' => $formula->category ? $formula->category->name : null,
                    ];
                });
        }, 'Active formulas retrieved successfully', 'Failed to retrieve active formulas');
    }

    /**
     * Get latest version for a formula if none selected
     */
    public function getLatestVersion($formulaId)
    {
        return $this->doDBTransaction(function () use ($formulaId) {
            $formula = Formulation::findOrFail($formulaId);
            
            $latestVersion = $formula->versions()
                ->orderBy('created_at', 'desc')
                ->first();

            if (!$latestVersion) {
                throw new \Exception('No versions found for this formula');
            }

            return [
                'id' => $latestVersion->id,
                'version_number' => $latestVersion->version_number,
                'version_type' => $latestVersion->version_type,
                'is_current' => $latestVersion->is_current,
                'status' => $latestVersion->status,
                'created_at' => $latestVersion->created_at->format('Y-m-d H:i:s'),
                'change_summary' => $latestVersion->change_summary,
            ];
        }, 'Latest version retrieved successfully', 'Failed to retrieve latest version');
    }

    /**
     * Get materials for formula with quantities
     */
    public function getFormulaMaterials($formulaId, Request $request)
    {
        $request->validate([
            'version_id' => 'nullable|exists:formulation_versions,id',
            'batch_size' => 'nullable|numeric|min:0.01',
            'production_quantity' => 'nullable|numeric|min:0.01',
        ]);

        return $this->doDBTransaction(function () use ($formulaId, $request) {
            $formula = Formulation::findOrFail($formulaId);
            
            // Get version - use provided version_id or current version
            if ($request->version_id) {
                $version = FormulationVersion::where('id', $request->version_id)
                    ->where('formulation_id', $formulaId)
                    ->firstOrFail();
            } else {
                $version = $formula->currentVersion;
                if (!$version) {
                    $version = $formula->versions()->orderBy('created_at', 'desc')->first();
                }
            }

            if (!$version) {
                throw new \Exception('No version found for this formula');
            }

            // Get batch size and production quantity
            $batchSize = $request->batch_size ?? $version->batch_size ?? 1;
            $productionQuantity = $request->production_quantity ?? 1;
            
            // Calculate scaling factor
            $scalingFactor = ($productionQuantity * $batchSize) / ($version->batch_size ?? 1);

            // Get ingredients with calculated quantities
            $ingredients = $version->ingredients()
                ->with(['rawProduct', 'unit', 'subunit'])
                ->get()
                ->map(function ($ingredient) use ($scalingFactor) {
                    $scaledQuantity = $ingredient->quantity * $scalingFactor;
                    
                    return [
                        'id' => $ingredient->id,
                        'raw_product_id' => $ingredient->raw_product_id,
                        'raw_product' => [
                            'id' => $ingredient->rawProduct->id,
                            'name' => $ingredient->rawProduct->name,
                            'code' => $ingredient->rawProduct->code,
                            'category' => $ingredient->rawProduct->category,
                        ],
                        'original_quantity' => $ingredient->quantity,
                        'scaled_quantity' => $scaledQuantity,
                        'unit' => [
                            'id' => $ingredient->unit->id,
                            'name' => $ingredient->unit->name,
                            'symbol' => $ingredient->unit->symbol,
                        ],
                        'subunit' => $ingredient->subunit ? [
                            'id' => $ingredient->subunit->id,
                            'name' => $ingredient->subunit->name,
                            'symbol' => $ingredient->subunit->symbol,
                        ] : null,
                        'cost' => $ingredient->cost,
                        'total_cost' => $ingredient->cost * $scaledQuantity,
                        'percentage' => $ingredient->percentage,
                    ];
                });

            return [
                'formula' => [
                    'id' => $formula->id,
                    'name' => $formula->formula_name,
                    'base_color' => $formula->base_color,
                ],
                'version' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'batch_size' => $version->batch_size,
                ],
                'scaling_info' => [
                    'batch_size' => $batchSize,
                    'production_quantity' => $productionQuantity,
                    'scaling_factor' => $scalingFactor,
                ],
                'materials' => $ingredients,
                'totals' => [
                    'total_cost' => $ingredients->sum('total_cost'),
                    'material_count' => $ingredients->count(),
                ],
            ];
        }, 'Formula materials retrieved successfully', 'Failed to retrieve formula materials');
    }

    /**
     * Get available raw materials for dropdown selection
     */
    public function getAvailableRawMaterials()
    {
        return $this->doDBTransaction(function () {
            $rawMaterials = RawProduct::with(['unit:id,name,short_name', 'rawProductCategory:id,name'])
                ->where('is_active', true)
                ->select(['id', 'title', 'item_code', 'unit_id', 'raw_product_category_id'])
                ->orderBy('created_at', 'DESC')
                ->get()
                ->map(function ($material) {
                    return [
                        'id' => $material->id,
                        'name' => $material->title,
                        'code' => $material->item_code,
                        'unit' => [
                            'id' => $material->unit->id ?? null,
                            'name' => $material->unit->name ?? 'Unit',
                            'short_name' => $material->unit->short_name ?? 'Unit',
                        ],
                        'category' => [
                            'id' => $material->rawProductCategory->id ?? null,
                            'name' => $material->rawProductCategory->name ?? 'Uncategorized',
                        ],
                    ];
                });

            return $rawMaterials;
        }, 'Available raw materials retrieved successfully', 'Failed to retrieve available raw materials');
    }
}