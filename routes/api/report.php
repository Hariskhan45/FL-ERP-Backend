<?php

use App\Http\Controllers\API\Reporting\AssetReportController;
use App\Http\Controllers\API\Reporting\FinanceReportController;
use App\Http\Controllers\API\Reporting\GeneralReportController;
use App\Http\Controllers\API\Reporting\InventoryReportController;
use App\Http\Controllers\API\Reporting\ManufacturingReportController;
use App\Http\Controllers\API\Reporting\PurchaseReportController;
use App\Http\Controllers\API\Reporting\ReportController;
use App\Http\Controllers\API\Reporting\SaleReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::controller(SaleReportController::class)->prefix('sales')->group(function () {
            Route::post('sales', 'salesReport');
            Route::post('customer-account', 'customerAccountReport');
            Route::post('customer-statement', 'customerStatementReport');
            Route::post('sale-report', 'getSalesReport');
        });

        Route::controller(PurchaseReportController::class)->prefix('purchases')->group(function () {
            Route::post('vendor-account', 'vendorAccountReport');
            Route::post('vendor-statement', 'vendorStatementReport');
            Route::post('purchase-report', 'getPurchaseReport');
        });

        Route::controller(FinanceReportController::class)->prefix('finance')->group(function () {
            Route::post('trial-balance-sheet', 'getTrialBalanceSheet');
            Route::post('expense-report', 'expenseReport');
            Route::post('income-report', 'incomeReport');
            Route::post('bank-statement', 'bankStatement');
        });

        Route::controller(InventoryReportController::class)->prefix('inventory')->group(function () {
            Route::post('raw-products', 'rawProductStock');
            Route::post('raw-products/print', 'rawProductStockPrint');
            Route::post('finish-goods', 'finishGoodsStock');
            Route::post('finish-goods/print', 'finishGoodsStockPrint');
            Route::get('stock-report', 'stockReport');
            Route::post('stock-alerts', 'stockAlerts');
            
            // STEP 18: Finished Goods Report - Formula Grouping
            Route::post('finished-goods-formula', 'finishedGoodsFormulaReport');
            
            // STEP 19: Filling Report - Single Batch with Breakdown
            Route::post('filling-report', 'fillingBatchReport');
        });

        Route::controller(GeneralReportController::class)->prefix('general')->group(function () {
            Route::post('outstanding', 'outstandingReport');
        });

        Route::controller(AssetReportController::class)->prefix('asset')->group(function () {

        });

        Route::controller(ManufacturingReportController::class)->prefix('manufacturing')->group(function () {

        });
    });
});
