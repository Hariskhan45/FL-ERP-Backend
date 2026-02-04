<?php


use App\Http\Controllers\API\Project\BillOfQuantityController;
use App\Http\Controllers\API\Project\BillOfQuantityItemTypeController;
use App\Http\Controllers\API\Project\ClientController;
use App\Http\Controllers\API\Project\ClientTypeController;
use App\Http\Controllers\API\Project\ConsultantController;
use App\Http\Controllers\API\Project\ProjectController;
use App\Http\Controllers\API\Project\ProjectTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {
        Route::controller(ProjectController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{project}', 'show');
            Route::get('/edit/{project}', 'edit');
            Route::post('/update/{project}', 'update');
            Route::delete('/{project}', 'destroy');
        });

        Route::controller(ProjectTypeController::class)->prefix('type')->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{projectType}', 'show');
            Route::get('/edit/{projectType}', 'edit');
            Route::post('/update/{projectType}', 'update');
            Route::delete('/{projectType}', 'destroy');
        });

        Route::prefix('client')->group(function () {
            Route::controller(ClientController::class)->group(function () {
                Route::get('/', 'index');
                Route::post('/store', 'store');
                Route::get('/show/{client}', 'show');
                Route::get('/edit/{client}', 'edit');
                Route::post('/update/{client}', 'update');
                Route::delete('/{client}', 'destroy');
            });

            Route::controller(ClientTypeController::class)->prefix('type')->group(function () {
                Route::get('/', 'index');
                Route::post('/store', 'store');
                Route::get('/show/{clientType}', 'show');
                Route::get('/edit/{clientType}', 'edit');
                Route::post('/update/{clientType}', 'update');
                Route::delete('/{clientType}', 'destroy');
            });
        });

        Route::prefix('bill-of-quantity')->group(function () {
            Route::controller(BillOfQuantityController::class)->group(function () {
                Route::get('/', 'index');
                Route::post('/store', 'store');
                Route::get('/show/{billOfQuantity}', 'show');
                Route::get('/edit/{billOfQuantity}', 'edit');
                Route::post('/update/{billOfQuantity}', 'update');
                Route::delete('/{billOfQuantity}', 'destroy');
            });

            Route::controller(BillOfQuantityItemTypeController::class)->prefix('item-type')->group(function () {
                Route::get('/', 'index');
                Route::post('/store', 'store');
                Route::get('/show/{billOfQuantityItemType}', 'show');
                Route::get('/edit/{billOfQuantityItemType}', 'edit');
                Route::post('/update/{billOfQuantityItemType}', 'update');
                Route::delete('/{billOfQuantityItemType}', 'destroy');
            });
        });


        Route::controller(ConsultantController::class)->prefix('consultant')->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{consultant}', 'show');
            Route::get('/edit/{consultant}', 'edit');
            Route::post('/update/{consultant}', 'update');
            Route::delete('/{consultant}', 'destroy');
        });
    });
});
