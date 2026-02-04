<?php

use App\Http\Controllers\API\Manufacturing\BaseColorCategoryController;
use App\Http\Controllers\API\Manufacturing\BatchSalePriceController;
use App\Http\Controllers\API\Manufacturing\ColorCodeController;
use App\Http\Controllers\API\Manufacturing\CostOptimizationController;
use App\Http\Controllers\API\Manufacturing\FillingController;
use App\Http\Controllers\API\Manufacturing\FormulationVersionController;
use App\Http\Controllers\API\Manufacturing\ManufacturingDashboard;
use App\Http\Controllers\API\Manufacturing\ProductAssemblyController;
use App\Http\Controllers\API\Manufacturing\ProductionController;
use App\Http\Controllers\API\Manufacturing\WastageController;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::prefix('dashboard')->controller(ManufacturingDashboard::class)->group(function () {
            // Route::post('account-totals', 'getAccountsTotals');
        });

        Route::prefix('color-code')->controller(ColorCodeController::class)->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/by-category/{category}', 'getColorsByCategory');
            Route::get('/color-category', 'colorCategoryList');
        });

        // Direct route for color codes (for frontend compatibility)
        Route::get('/color-code', [ColorCodeController::class, 'index']);

        Route::prefix('base-color-category')->controller(BaseColorCategoryController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::post('/store', 'store');
            Route::put('/update/{id}', 'update');
            Route::delete('/destroy/{id}', 'destroy');
        });

        Route::prefix('product-assemblies')->controller(ProductAssemblyController::class)->group(function () {
            Route::get('/all','index');
            Route::post('/','store');
            Route::get('/{productAssembly}','show');
            Route::get('/edit/{productAssembly}','edit');
            Route::post('/update/{productAssembly}','update');
            Route::post('/delete','destroy');
            Route::post('/archive','archive');
            Route::get('/items/{productAssembly}','assemblyItems');
            Route::post('/print','getProductAssemblyForPrint');
            Route::get('/trash','trashItems');
            Route::post('/restore','restore');
            Route::post('/lab-reference/store','storeLabReference');
            Route::post('/get-cost','getCostByFormula');
        });

        // Cost Optimization Routes
        Route::prefix('cost-optimization')->controller(CostOptimizationController::class)->group(function () {
            Route::get('/', 'index'); // List formulas with optimization opportunities
            Route::get('/data-quality', 'checkDataQuality'); // Check data quality for all raw products
            Route::get('/analysis/{formula_id}', 'analysis'); // Formula cost analysis detail view
            Route::post('/optimize/{formula_id}', 'optimize'); // Optimize single formula
            Route::post('/bulk-optimize', 'bulkOptimize'); // Bulk optimize multiple formulas
            Route::post('/replace', 'replace'); // Apply optimization (update or new version)
        });
        
        // Formula version management routes
        Route::prefix('formula')->controller(CostOptimizationController::class)->group(function () {
            Route::post('/validate-version', 'validateVersion'); // Validate formula version
            Route::get('/{formula_id}/versions', 'listVersions'); // List formula versions
        });
        
        // Raw material utility route
        Route::get('/raw-material/{id}/validated-price', [CostOptimizationController::class, 'getValidatedPrice']);
        
        // Legacy cost optimization routes (for backward compatibility)
        Route::get('/cost-optimization-legacy', [ProductAssemblyController::class, 'getCostOptimization']);
        Route::prefix('formulas')->controller(ProductAssemblyController::class)->group(function () {
            Route::get('/cost-optimization', 'getCostOptimization');
            Route::post('/{productAssembly}/optimize-price', 'optimizePrice');
            Route::get('/{productAssembly}/cost-analysis', 'getCostAnalysis');
        });

        Route::prefix('assembly-items')->controller(ProductAssemblyController::class)->group(function () {
            Route::put('/bulk-update-prices', 'bulkUpdatePrices');
        });

        Route::prefix('formula-production')->group(function () {
            Route::get('/', [ProductionController::class, 'index']);
            Route::post('/', [ProductionController::class, 'store']);
            
            // New routes for stage consumption
            Route::post('/initiate-with-consumption', [ProductionController::class, 'initiateWithConsumption']);
            Route::get('/{productionId}/stages/{stageId}/consumption', [ProductionController::class, 'getStageConsumption']);
            Route::get('/{formulaId}/materials', [ProductionController::class, 'getFormulaMaterials']);
            
            // Restart production endpoint
            Route::post('/restart', [ProductionController::class, 'restartProduction']);
            
            Route::get('/{production}', [ProductionController::class, 'show']);
            Route::get('/edit/{production}', [ProductionController::class, 'edit']);
            Route::post('/update/{production}', [ProductionController::class, 'update']);
            Route::delete('/{production}', [ProductionController::class, 'destroy']);
            Route::post('/items', [ProductionController::class, 'productionItems']);
            Route::get('/production/pending/{productAssembly}', [ProductionController::class, 'pendingProductions']);
            Route::post('/print', [ProductionController::class, 'printProduction']);
            Route::post('/by-product-assembly', [ProductionController::class, 'getProductionByProductAssembly']);
            
            // New endpoint for productions with remaining quantities
            Route::post('/production/with-remaining', [FillingController::class, 'getProductionsWithRemaining']);
        });

        // Production Stage API endpoints
        Route::get('/productions/{id}/current-stage', [ProductionController::class, 'getCurrentStage']);
        Route::get('/productions/{id}/next-stages', [ProductionController::class, 'getNextStages']);
        Route::get('/productions/{production}/stock-movements', [ProductionController::class, 'getStockTransactions']);

        // Material Summary and Filling Cost Calculation endpoints
        Route::get('/productions/{productionId}/material-summary', [ProductionController::class, 'getMaterialSummary']);
        Route::post('/productions/{productionId}/calculate-filling-cost', [ProductionController::class, 'calculateFillingCost']);
        Route::get('/productions/{productionId}/filling-details', [ProductionController::class, 'getFillingDetails']);


        
        Route::controller(WastageController::class)->prefix('wastage')->group(function () {
            Route::get('/all', 'index');
            Route::post('/store', 'store');
            Route::get('/{wastage}', 'show');
            Route::get('/edit/{wastage}', 'edit');
            Route::post('/update/{wastage}', 'update');
            Route::delete('/{wastage}', 'destroy');
        });

        Route::prefix('filling')->controller(FillingController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{filling}', 'show');
            Route::get('/edit/{filling}', 'edit');
            Route::post('/update/{filling}', 'update');
            Route::delete('/{filling}', 'destroy');
            Route::get('/list/pending', 'pendingFillings');
            Route::get('/list/by-product-assembly/{formulationId}', 'byFormulation');
            Route::post('/latest-retail-price', 'latestRetailPrice');
            Route::post('/calculate-suggested-retail-price', 'calculateSuggestedRetailPrice');
            Route::post('/print', 'printFillings');
            Route::post('/report-list/by-product-assembly', 'getListByProductAssembly');
            
            // STEP 9: Calculate adjusted batch size (auto-includes previous batch remaining)
            Route::post('/calculate-adjusted-batch-size', 'calculateAdjustedBatchSize');
            
            // STEP 10: Calculate filling details using adjusted batch size
            Route::post('/calculate-filling-details', 'calculateFillingDetails');
            
            // STEP 11 & 12: Get filling materials with capacity information
            Route::get('/materials', 'getFillingMaterials');
            Route::get('/materials/{id}', 'getFillingMaterialDetails');
            
            // STEP 29 & 30: Calculate drum filling cost
            Route::post('/calculate-drum-cost', 'calculateDrumCost');
            Route::get('/production-cost-summary/{productionId}', 'getProductionCostSummary');
        });

        // Formula Version Ingredients endpoint
        Route::get('/formula-versions/{versionId}/ingredients', [FormulationVersionController::class, 'getVersionIngredients']);
        
        // Mark version as current endpoint
        Route::post('/formula-versions/{versionId}/mark-as-current', [FormulationVersionController::class, 'markAsCurrent']);

        // Batch Sale Price Routes
        Route::prefix('batch-sale-prices')->controller(BatchSalePriceController::class)->group(function () {
            Route::get('/production/{productionId}', 'getForProduction');
            Route::post('/production/{productionId}', 'update');
            Route::get('/production/{productionId}/check', 'checkPricesSet');
        });
    });
});
