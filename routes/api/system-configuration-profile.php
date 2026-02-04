<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\Workspace\SystemConfigurationProfileController;

Route::middleware(['auth:sanctum'])->group(function () {
    Route::prefix('system-configuration-profile')->group(function () {
        Route::get('/', [SystemConfigurationProfileController::class, 'index']);
        Route::post('/store', [SystemConfigurationProfileController::class, 'store']);
        Route::get('/{profile}', [SystemConfigurationProfileController::class, 'show']);
        Route::put('/{profile}', [SystemConfigurationProfileController::class, 'update']);
        Route::delete('/{profile}', [SystemConfigurationProfileController::class, 'destroy']);
        Route::put('/{profile}/activate', [SystemConfigurationProfileController::class, 'activate']);
        Route::put('/{profile}/deactivate', [SystemConfigurationProfileController::class, 'deactivate']);
        Route::post('/{profile}/assign-to-branch', [SystemConfigurationProfileController::class, 'assignToBranch']);
        Route::post('/{profile}/unassign-from-branch', [SystemConfigurationProfileController::class, 'unassignFromBranch']);
    });
});
