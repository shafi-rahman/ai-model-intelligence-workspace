<?php

namespace App\Providers;

use App\Modules\Organization\Support\TenantContext;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
