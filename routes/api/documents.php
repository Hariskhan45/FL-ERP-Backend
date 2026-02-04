<?php

use App\Http\Controllers\API\Purchase\PurchaseDashboard;
use App\Http\Controllers\API\Sale\SaleDashboard;
use Illuminate\Support\Facades\Route;


Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::prefix('dashboard')->controller(PurchaseDashboard::class)->group(function () {
            Route::post('statistics', 'getStatistics');
            Route::get('month-wise-purchases', 'getMonthWisePurchases');
            Route::post('top-ten-purchases', 'getTopTenPurchases');
            Route::get('recent-purchases', 'getRecentPurchases');
        });



    });
});
