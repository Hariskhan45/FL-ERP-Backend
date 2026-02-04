<?php

use App\Http\Controllers\API\Helpdesk\ReceivedCallController;
use App\Http\Controllers\API\Helpdesk\VisitorController;
use Illuminate\Support\Facades\Route;

Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance'])->group(function () {
        Route::prefix('received-call')->controller(ReceivedCallController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/{receivedCall}', 'show');
            Route::get('/edit/{receivedCall}', 'edit');
            Route::post('/update/{receivedCall}', 'update');
            Route::delete('/{receivedCall}', 'destroy');
            Route::post('/update/status/{receivedCall}', 'updateStatus');
            Route::post('/assign/{receivedCall}', 'assign');
        });

        Route::prefix('visitor')->controller(VisitorController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/store', 'store');
            Route::get('/{visitor}', 'show');
            Route::get('/edit/{visitor}', 'edit');
            Route::post('/update/{visitor}', 'update');
            Route::delete('/{visitor}', 'destroy');
            Route::post('/update/status/{visitor}', 'updateStatus');
            Route::post('/assign/{visitor}', 'assign');
        });
    });
});
