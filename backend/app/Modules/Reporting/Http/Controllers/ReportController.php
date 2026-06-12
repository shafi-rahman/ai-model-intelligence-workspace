<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Http\Controllers;

use App\Modules\Reporting\Support\ReportingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController
{
    public function __construct(private readonly ReportingService $reports) {}

    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->reports->summary()]);
    }

    public function usage(Request $request): JsonResponse
    {
        $groupBy = in_array($request->query('group_by'), ['provider', 'model', 'day'], true)
            ? (string) $request->query('group_by') : 'provider';

        $rows = $this->reports->usageRows($groupBy, $request->query('from'), $request->query('to'))
            ->map(fn ($r) => [
                'label' => $r->label,
                'requests' => (int) $r->requests,
                'tokens' => (int) $r->tokens,
                'cost' => round((float) $r->cost, 6),
            ]);

        return response()->json(['group_by' => $groupBy, 'data' => $rows]);
    }

    /** CSV export of the usage report. */
    public function usageCsv(Request $request): StreamedResponse
    {
        $groupBy = in_array($request->query('group_by'), ['provider', 'model', 'day'], true)
            ? (string) $request->query('group_by') : 'provider';
        $rows = $this->reports->usageRows($groupBy, $request->query('from'), $request->query('to'));

        return response()->streamDownload(function () use ($groupBy, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [$groupBy, 'requests', 'tokens', 'cost']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->label, (int) $r->requests, (int) $r->tokens, round((float) $r->cost, 6)]);
            }
            fclose($out);
        }, 'usage-report.csv', ['Content-Type' => 'text/csv']);
    }
}
