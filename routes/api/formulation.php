<?php

use App\Http\Controllers\API\Manufacturing\FormulationController;
use App\Http\Controllers\API\Manufacturing\FormulationVersionController;
use App\Http\Controllers\API\Manufacturing\VersionIngredientController;
use App\Http\Controllers\API\Manufacturing\VersionCostController;
use App\Http\Controllers\API\Manufacturing\FormulaTypeController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\Manufacturing\CostOptimizationController;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        // Formula Types Management Routes
        Route::prefix('formulations')->group(function () {
            Route::apiResource('formula-types', FormulaTypeController::class);
        });

        // Alternative routes for frontend compatibility
        Route::get('/formula-types', [FormulaTypeController::class, 'index']);

        // New Formula and Version API endpoints
        Route::get('/formulations/active', [FormulationController::class, 'getActiveFormulas']);
        Route::get('/formulations/{id}/latest-version', [FormulationController::class, 'getLatestVersion']);
        Route::get('/formulations/{id}/materials', [FormulationController::class, 'getFormulaMaterials']);

// Formulation Management Routes
        Route::prefix('formulations')->controller(FormulationController::class)->group(function () {
            Route::get('/all', 'index');
            Route::post('/', 'store');
            Route::get('/show/{formulation}', 'show');
            Route::get('/edit/{formulation}', 'edit');
            Route::post('/update/{formulation}', 'update');
            Route::post('/delete', 'destroy');
            Route::post('/archive', 'archive');
            Route::get('/archived', 'getArchivedFormulations');
            Route::get('/archived/{id}', 'getArchivedFormulation');
            Route::post('/restore', 'restoreFormulations');
            Route::delete('/permanent-delete', 'permanentDelete');
            Route::put('/{id}/archive', 'archive');
            Route::get('/trash', 'trashItems');
            Route::post('/print', 'getFormulationForPrint');

            //get related items
            Route::get('/items/{formulation}','formulationItems');
            
            // Formulation version routes
            Route::get('/{id}/versions', 'getFormulationVersions');
            Route::post('/{id}/versions', [FormulationVersionController::class, 'store']);
            Route::get('/{id}/versions/{versionId}', [FormulationVersionController::class, 'show']);
            Route::put('/{id}/versions/{versionId}', [FormulationVersionController::class, 'update']);
            Route::delete('/{id}/versions/{versionId}', [FormulationVersionController::class, 'destroy']);
            Route::post('/{id}/versions/{versionId}/set-current', [FormulationVersionController::class, 'setCurrentVersion']);
            
            // Cost optimization route
            Route::get('/{id}/cost-optimization', 'getCostOptimizationData');

            Route::post('/{id}/optimize','optimize');

            Route::post('/validate-version','validateVersion');
        });

         Route::prefix('cost-optimization')->controller(CostOptimizationController::class)->group(function () {
            Route::get('/all', 'index'); // List formulas with optimization opportunities
            // Route::get('/data-quality', 'checkDataQuality'); // Check data quality for all raw products
            // Route::get('/analysis/{formula_id}', 'analysis'); // Formula cost analysis detail view
            // Route::post('/optimize/{formula_id}', 'optimize'); // Optimize single formula
            // Route::post('/bulk-optimize', 'bulkOptimize'); // Bulk optimize multiple formulas
            // Route::post('/replace', 'replace'); // Apply optimization (update or new version)
        });

        // Formulation Version Management Routes
        Route::prefix('formulation-versions')->controller(FormulationVersionController::class)->group(function () {
            Route::get('/all', 'index');
            Route::post('/', 'store');
            Route::get('/{version}', 'show');
            Route::get('/edit/{version}', 'edit');
            Route::post('/update/{version}', 'update');
            Route::post('/delete', 'destroy');
            Route::get('/by-formulation/{formulation}', 'getVersionsByFormulation');
            Route::post('/set-current/{version}', 'setCurrentVersion');
            Route::get('/compare/{fromVersion}/{toVersion}', 'compareVersions');
            Route::post('/duplicate/{version}', 'duplicateVersion');
        });

        // Version Ingredient Management Routes
        Route::prefix('version-ingredients')->controller(VersionIngredientController::class)->group(function () {
            Route::get('/all', 'index');
            Route::post('/', 'store');
            Route::get('/{ingredient}', 'show');
            Route::get('/edit/{ingredient}', 'edit');
            Route::post('/update/{ingredient}', 'update');
            Route::post('/delete', 'destroy');
            Route::get('/by-version/{version}', 'getIngredientsByVersion');
            Route::post('/bulk-update', 'bulkUpdate');
            Route::post('/calculate-totals/{version}', 'calculateTotals');
        });

        // Version Cost Management Routes
        Route::prefix('version-costs')->controller(VersionCostController::class)->group(function () {
            Route::get('/all', 'index');
            Route::post('/', 'store');
            Route::get('/{cost}', 'show');
            Route::get('/edit/{cost}', 'edit');
            Route::post('/update/{cost}', 'update');
            Route::post('/delete', 'destroy');
            Route::get('/by-version/{version}', 'getCostsByVersion');
            Route::get('/by-formulation/{formulation}', 'getCostsByFormulation');
            Route::post('/calculate/{version}', 'calculateCosts');
            Route::post('/recalculate-all', 'recalculateAllCosts');
            Route::get('/cost-analysis/{version}', 'getCostAnalysis');
            Route::get('/cost-comparison/{fromVersion}/{toVersion}', 'compareCosts');
        });

        // Formulation Utility Routes
        Route::prefix('formulation-utils')->group(function () {
            Route::get('/raw-materials', [FormulationController::class, 'getAvailableRawMaterials']);
            Route::get('/units', [FormulationController::class, 'getAvailableUnits']);
            Route::post('/validate-formula', [FormulationController::class, 'validateFormula']);
            Route::get('/cost-summary/{formulation}', [FormulationController::class, 'getCostSummary']);
        });

        // Formulation Reports Routes
        Route::prefix('formulation-reports')->group(function () {
            Route::get('/cost-trends/{formulation}', [VersionCostController::class, 'getCostTrends']);
            Route::get('/ingredient-usage/{ingredient}', [VersionIngredientController::class, 'getIngredientUsageReport']);
            Route::get('/version-history/{formulation}', [FormulationVersionController::class, 'getVersionHistory']);
            Route::post('/export-formulation', [FormulationController::class, 'exportFormulation']);
        });
        
    });

    });