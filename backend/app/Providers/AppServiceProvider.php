<?php

namespace App\Providers;

use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\Support\NullProviderConnectionTester;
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

        // Default no-op key tester; replaced by a driver-backed tester later.
        $this->app->bind(ProviderConnectionTester::class, NullProviderConnectionTester::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
