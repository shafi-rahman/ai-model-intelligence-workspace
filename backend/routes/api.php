<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Provider\Http\Controllers\ProviderController;
use App\Modules\Provider\Http\Controllers\ProviderKeyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public auth endpoints.
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);

    // Authenticated endpoints.
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        // Global provider catalog (not tenant-specific).
        Route::get('providers', [ProviderController::class, 'index']);

        // Tenant-scoped endpoints (TenantContext set from the current organization).
        Route::middleware('tenant')->group(function () {
            Route::get('provider-keys', [ProviderKeyController::class, 'index']);
            Route::post('provider-keys', [ProviderKeyController::class, 'store']);
            Route::delete('provider-keys/{providerKey}', [ProviderKeyController::class, 'destroy']);
            Route::post('provider-keys/{providerKey}/test', [ProviderKeyController::class, 'test']);
        });
    });
});
