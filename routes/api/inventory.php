<?php


use App\Http\Controllers\API\Inventory\InventoryDashboard;
use App\Http\Controllers\API\Inventory\RawProductController;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {
        Route::prefix('dashboard')->controller(InventoryDashboard::class)->group(function () {
            Route::get('statistics', 'getStatistics');
            Route::get('chart', 'getChartValues');
            Route::get('recent-purchases', 'getRecentPurchases');
        });

        Route::prefix('raw-product')->controller(RawProductController::class)->group(function () {
            Route::group(['prefix' => 'category'], function () {
                Route::get('/all', 'getRawProductCategories');
                Route::post('/store', 'storeRawProductCategory');
                Route::post('/update/{rawProductCategory}', 'updateRawProductCategory');
                Route::post('/delete', 'destroyRawProductCategory');
            });
        });
        
        Route::prefix('raw-products')->controller(RawProductController::class)->group(function () {
            Route::get('/','index');
            Route::post('/','store');
            Route::get('/{rawProduct}','show');
            Route::get('/edit/{rawProduct}','edit');
            Route::post('/update/{rawProduct}','update');
            Route::post('/delete','destroy');
            Route::post('/print','getProductForPrint');
            Route::get('/trash','trashItems');
            Route::post('/restore','restore');
            Route::get('/get-valuated-price/{rawProduct}','getValuatedPriced');
            Route::get('/generate-code/{rawProductCategory}','generateRawProductCode');
            Route::get('/{rawProduct}/purchase-history','purchaseHistory');

            Route::group(['prefix' => 'category'], function () {
                Route::get('/all', 'getRawProductCategories');
                Route::post('/store', 'storeRawProductCategory');
                Route::post('/update/{rawProductCategory}', 'updateRawProductCategory');
                Route::post('/delete', 'destroyRawProductCategory');
            });
        });

        Route::prefix('materials')->controller(RawProductController::class)->group(function () {
            Route::get('/packing', 'getPackingMaterials');
        });
    });
});
