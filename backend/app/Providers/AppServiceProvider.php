<?php

namespace App\Providers;

use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\Support\DriverConnectionTester;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Active-tenant holder for the BelongsToOrganization global scope.
        // Set per-request by tenancy middleware (added with the auth flow).
        $this->app->singleton(TenantContext::class);

        // Driver-backed key tester (NullProviderConnectionTester remains the
        // fallback for providers without a driver, handled inside the tester).
        $this->app->bind(ProviderConnectionTester::class, DriverConnectionTester::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Authorize websocket channels with a bearer token (SPA frontend).
        Broadcast::routes(['middleware' => ['auth:sanctum']]);
    }
}
