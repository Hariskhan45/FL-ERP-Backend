<?php

use App\Http\Controllers\API\Admin\AttachmentController;
use App\Http\Controllers\API\Admin\LoginActivityController;
use App\Http\Controllers\API\Admin\UserController;
use App\Http\Controllers\API\Admin\PermissionController;
use App\Http\Controllers\API\Admin\PolicyController;
use App\Http\Controllers\API\Admin\UserPermissionController;
use App\Models\Admin\LoginActivity;
use App\Models\Admin\Permission;
use App\Models\Admin\Policy;
use App\Models\Admin\UserPolicyAssignment;
use App\Http\Controllers\API\Purchase\PurchaseDashboard;
use App\Http\Controllers\API\Sale\SaleDashboard;
use Illuminate\Support\Facades\Route;


Route::middleware('timezone')->group(function () {
    Route::middleware(['auth:sanctum', 'verify.ip', 'maintenance', 'branch.context'])->group(function () {
        // Custom model binding - skip global scopes during route resolution
        // The scopes (company/branch) are applied in controllers where auth is available
        Route::bind('policy', function ($value) {
            return Policy::withoutGlobalScopes(['company', 'branch'])->findOrFail($value);
        });
        Route::bind('permission', function ($value) {
            return Permission::findOrFail($value); // Permission doesn't extend BaseModel
        });
        Route::bind('assignment', function ($value) {
            return UserPolicyAssignment::findOrFail($value); // Doesn't extend BaseModel, no scopes to bypass
        });
        Route::bind('loginActivity', function ($value) {
            return LoginActivity::findOrFail($value);
        });

        Route::prefix('document')->controller(AttachmentController::class)->group(function () {
            Route::post('/upload', 'uploadDocument');
            Route::post('/delete', 'deleteDocument');
        });

        // User management routes
        Route::prefix('user')->controller(UserController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::post('/{user}/reset-password', 'resetPassword');
            Route::post('/{user}/toggle-active', 'toggleActive');
            Route::get('/{user}', 'show');
            Route::put('/{user}', 'update');
            Route::post('/{user}', 'update'); // Alternative POST for update
            Route::delete('/{user}', 'destroy');
            Route::get('/handle-favourite-plugin', 'handleFavouritePlugin');
            Route::get('/get-login-rules/{user}', 'getUserLoginRules');
            Route::post('/store-login-rule', 'storeUserLoginRule');
            Route::get('/delete-login-rule/{rule}', 'deleteLoginRule');
        });

        // Login Activity / Session management routes
        Route::prefix('login-activity')->controller(LoginActivityController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/{loginActivity}/force-logout', 'forceLogout');
            Route::post('/bulk-force-logout', 'bulkForceLogout');
        });

        // Permission management routes
        Route::prefix('permission')->controller(PermissionController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/{permission}', 'show');
            Route::put('/{permission}', 'update');
            Route::post('/{permission}', 'update'); // Alternative POST for update
            Route::delete('/{permission}', 'destroy');
        });

        // Policy management routes
        Route::prefix('policy')->controller(PolicyController::class)->group(function () {
            // Non-parameter routes first
            Route::get('/', 'index');
            Route::post('/', 'store');

            // Parameter-based routes (more specific first)
            Route::post('/{policy}/assign-user', 'assignUser');
            Route::post('/{policy}/revoke-user', 'revokeUser');
            Route::post('/{policy}/toggle-status', 'toggleStatus');
            Route::post('/{policy}/toggle-default', 'toggleDefault');
            Route::post('/{policy}/permissions/sync', 'syncPermissions');
            Route::get('/{policy}/permissions', 'getPermissions');
            Route::post('/{policy}/permissions', 'addPermission');
            Route::delete('/{policy}/permissions/{permission}', 'removePermission');

            // Generic CRUD on parameter
            Route::get('/{policy}', 'show');
            Route::put('/{policy}', 'update');
            Route::post('/{policy}', 'update'); // Alternative POST for update
            Route::delete('/{policy}', 'destroy');
        });

        // Policy Assignments routes
        Route::prefix('policy-assignment')->controller(\App\Http\Controllers\API\Admin\PolicyAssignmentController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('/expiring', 'getExpiringAssignments');
            Route::post('/bulk-revoke', 'bulkRevoke');
            Route::get('/user/{user}', 'getUserAssignments');
            Route::get('/{assignment}', 'show');
            Route::put('/{assignment}', 'update');
            Route::delete('/{assignment}', 'destroy');
            Route::post('/{assignment}/renew', 'renew');
            Route::post('/{assignment}/revoke', 'revoke');
            Route::post('/{assignment}/request-renewal', 'requestRenewal');
        });

        // User Permissions routes (for current user's permissions)
        Route::prefix('my-permissions')->controller(UserPermissionController::class)->group(function () {
            Route::get('/', 'getMyPermissions');
            Route::post('/check', 'checkPermissions');
            Route::post('/level', 'getPermissionLevel');
        });
    });
});
