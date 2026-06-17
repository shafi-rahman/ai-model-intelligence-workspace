<?php

namespace App\Providers;

use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\Support\DriverConnectionTester;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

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
        $this->assertSafeProductionConfig();
        $this->configureRateLimiting();
        $this->configurePasswordPolicy();

        // Generate https:// URLs behind a TLS-terminating proxy in production.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Broadcasting auth route + channels registered via withBroadcasting()
        // (auth:sanctum) in bootstrap/app.php.
    }

    /**
     * Fail fast at boot on dangerous production misconfiguration, rather than
     * silently shipping debug pages / default credentials / a missing app key.
     */
    private function assertSafeProductionConfig(): void
    {
        // Only guard the request-serving path. Skipping console keeps build-time
        // bootstrapping (composer package:discover) and ops commands (migrate,
        // key:generate) working; a misconfigured server still fails closed because
        // every HTTP request — including the /up healthcheck — trips this guard.
        if (! $this->app->environment('production') || $this->app->runningInConsole()) {
            return;
        }

        $problems = [];
        if (config('app.debug')) {
            $problems[] = 'APP_DEBUG must be false in production (leaks stack traces & env).';
        }
        if (empty(config('app.key'))) {
            $problems[] = 'APP_KEY is empty (encryption of BYOK keys & sessions is impossible).';
        }
        if (config('database.connections.pgsql.password') === 'secret') {
            $problems[] = 'DB_PASSWORD is still the default "secret".';
        }

        if ($problems !== []) {
            throw new \RuntimeException('Refusing to boot in production: '.implode(' ', $problems));
        }
    }

    /**
     * Named rate limiters. The threat model: brute-forcing auth, and a single
     * tenant exhausting their (or our) provider quota via the LLM endpoints.
     */
    private function configureRateLimiting(): void
    {
        // Auth: per-credential + IP, cheap to brute force otherwise.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));

        // LLM-backed endpoints: key by organization (the BYOK quota is shared
        // across the org's members), falling back to user/IP.
        RateLimiter::for('llm', function (Request $request) {
            $user = $request->user();
            $key = $user?->current_organization_id ?: $user?->id ?: $request->ip();

            return Limit::perMinute(30)->by('llm:'.$key);
        });

        // Coarse defence-in-depth across all authenticated endpoints.
        RateLimiter::for('api', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return Limit::perMinute(120)->by('api:'.$key);
        });
    }

    /**
     * Strong default password policy (registration / member invites).
     */
    private function configurePasswordPolicy(): void
    {
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));
    }
}
