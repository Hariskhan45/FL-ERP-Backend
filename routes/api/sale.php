<?php

use App\Http\Controllers\API\Sale\SaleDashboard;
use App\Http\Controllers\API\Sale\SaleInvoiceController;
use App\Http\Controllers\API\Sale\SaleOrderController;
use Illuminate\Support\Facades\Route;


Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::prefix('dashboard')->controller(SaleDashboard::class)->group(function () {
            Route::post('statistics', 'getStatistics');
            Route::get('month-wise-sales', 'getMonthWiseSales');
            Route::post('top-ten-sales', 'getTopTenSales');
            Route::get('recent-sales', 'getRecentSales');
        });

        Route::prefix('sale-invoice')->controller(SaleInvoiceController::class)->group(function() {
            Route::post('/list/for-commission', 'getSaleInvoicesForCommissions');
            Route::post('/update/{saleInvoice}', 'update');
            
            // STEP 14: Formula-wise available stock for sales
            Route::get('/available-stock', 'getAvailableStock');
            Route::get('/formula-stock/{formulaId}', 'getFormulaStock');
            
            // STEP 16: Formula-based sale item creation with FIFO allocation
            Route::post('/formula-based-item', 'createFormulaBasedSaleItem');
            Route::post('/check-formula-stock', 'checkFormulaStockAvailability');
        });

        Route::prefix('sale-order')->controller(SaleOrderController::class)->group(function() {
            Route::get('/get-all', 'index');
            Route::post('/store', 'store');
            Route::get('/details/{saleOrder}', 'show');
            Route::post('/update/{saleOrder}', 'update');
            Route::delete('/delete/{saleOrder}', 'destroy');
            Route::get('/without-invoice', 'getOrdersWithoutInvoice');
            Route::get('/without-quotation', 'getOrdersWithoutQuotation');
            Route::get('/{id}/items', 'getOrderItems');
        });
    });
});
