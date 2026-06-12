<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\Chat\Models\Message;
use App\Modules\Comparison\Models\Comparison;
use App\Modules\Organization\Models\Organization;
use App\Modules\Reporting\Models\UsageLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prometheus text-exposition metrics (PRD §22). Global counts (no tenant scope).
 * Optionally token-guarded; in production restrict at the network layer too.
 */
class MetricsController
{
    public function __invoke(Request $request): Response
    {
        $token = config('metrics.token');
        if ($token && ! hash_equals((string) $token, (string) ($request->query('token') ?? $request->bearerToken()))) {
            return response('Unauthorized', 401);
        }

        $metrics = [
            ['amiw_users_total', 'Registered users', User::count()],
            ['amiw_organizations_total', 'Organizations', Organization::count()],
            ['amiw_comparisons_total', 'Comparisons created', Comparison::count()],
            ['amiw_chat_messages_total', 'Chat messages', Message::count()],
            ['amiw_usage_requests_total', 'Provider calls logged', UsageLog::count()],
            ['amiw_failed_jobs_total', 'Failed queue jobs', DB::table('failed_jobs')->count()],
        ];

        $lines = [];
        foreach ($metrics as [$name, $help, $value]) {
            $lines[] = "# HELP {$name} {$help}";
            $lines[] = "# TYPE {$name} gauge";
            $lines[] = "{$name} {$value}";
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
