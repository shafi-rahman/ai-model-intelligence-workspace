<?php

use App\Console\Commands\ReapStuckRuns;
use App\Modules\Auth\Http\Middleware\SetTenant;
use App\Modules\Organization\Http\Middleware\EnsurePermission;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Register /broadcasting/auth with the Sanctum guard (token-based SPA) instead
    // of the default web/session guard.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a TLS-terminating LB/ingress, honour X-Forwarded-* so the app sees
        // the real client IP (rate limiting) and https scheme.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'tenant' => SetTenant::class,
            'permission' => EnsurePermission::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Backstop for jobs killed without running failed() (SIGKILL/OOM/timeout).
        $schedule->command(ReapStuckRuns::class)->everyFiveMinutes()->withoutOverlapping();
        // Keep the failed-jobs + batches tables from growing unbounded.
        $schedule->command('queue:prune-failed --hours=168')->daily();
        $schedule->command('queue:prune-batches --hours=168')->daily();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report exceptions to Sentry (no-op when SENTRY_LARAVEL_DSN is unset).
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
