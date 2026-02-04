<?php


use App\Http\Controllers\API\Finance\ChequeController;
use App\Http\Controllers\API\Finance\InternalTransferController;
use App\Http\Controllers\API\Finance\FinanceDashboard;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {

        Route::prefix('dashboard')->controller(FinanceDashboard::class)->group(function () {
            Route::post('account-totals', 'getAccountsTotals');
        });

        Route::prefix('internal-transfer')->controller(InternalTransferController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{internalTransfer}', 'show');
            Route::get('/edit/{internalTransfer}', 'edit');
            Route::post('/update/{internalTransfer}', 'update');
            Route::delete('/{internalTransfer}', 'destroy');
        });

        Route::prefix('cheques')->controller(ChequeController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/show/{cheque}', 'show');
            Route::get('/edit/{cheque}', 'edit');
            Route::post('/update/{cheque}', 'update');
            Route::delete('/{cheque}', 'destroy');
            Route::post('/update/status/{cheque}', 'updateChequeStatus');
        });
    });
});
