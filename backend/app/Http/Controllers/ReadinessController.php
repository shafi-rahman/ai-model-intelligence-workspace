<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;

/**
 * Readiness probe — 200 only when hard dependencies (Postgres + Redis) are
 * reachable. Distinct from /up (liveness): a failing /readyz pulls the instance
 * out of the load-balancer rotation without killing the container.
 */
class ReadinessController
{
    public function __invoke(): Response
    {
        $checks = [];
        $ok = true;

        try {
            DB::connection()->getPdo();
            $checks['database'] = 'ok';
        } catch (\Throwable $e) {
            $checks['database'] = 'down';
            $ok = false;
        }

        try {
            Redis::connection()->ping();
            $checks['redis'] = 'ok';
        } catch (\Throwable $e) {
            $checks['redis'] = 'down';
            $ok = false;
        }

        return response()->json(
            ['status' => $ok ? 'ready' : 'unavailable', 'checks' => $checks],
            $ok ? 200 : 503,
        );
    }
}
