<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Support;

use App\Modules\Reporting\Models\UsageLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Aggregates usage_logs + cost_logs for the active organization. All queries start
 * from the (tenant-scoped) UsageLog model, so org isolation is automatic.
 */
final class ReportingService
{
    /** Scoped base query joined to cost_logs (1:1) for cost sums. */
    private function base(): Builder
    {
        return UsageLog::query()
            ->leftJoin('cost_logs', 'cost_logs.usage_log_id', '=', 'usage_logs.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $totals = (clone $this->base())
            ->selectRaw('count(*) as requests')
            ->selectRaw('coalesce(sum(usage_logs.input_tokens + usage_logs.output_tokens), 0) as tokens')
            ->selectRaw('coalesce(sum(cost_logs.cost), 0) as cost')
            ->first();

        return [
            'totals' => [
                'requests' => (int) ($totals->requests ?? 0),
                'tokens' => (int) ($totals->tokens ?? 0),
                'cost' => round((float) ($totals->cost ?? 0), 6),
            ],
            'by_provider' => $this->byProvider(),
            'top_models' => $this->topModels(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function byProvider(): array
    {
        return $this->base()
            ->join('providers', 'providers.id', '=', 'usage_logs.provider_id')
            ->groupBy('providers.name')
            ->selectRaw('providers.name as provider')
            ->selectRaw('count(*) as requests')
            ->selectRaw('coalesce(sum(usage_logs.input_tokens + usage_logs.output_tokens), 0) as tokens')
            ->selectRaw('coalesce(sum(cost_logs.cost), 0) as cost')
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($r) => [
                'provider' => $r->provider,
                'requests' => (int) $r->requests,
                'tokens' => (int) $r->tokens,
                'cost' => round((float) $r->cost, 6),
            ])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function topModels(int $limit = 5): array
    {
        return $this->base()
            ->join('models', 'models.id', '=', 'usage_logs.model_id')
            ->groupBy('models.name')
            ->selectRaw('models.name as model')
            ->selectRaw('count(*) as requests')
            ->selectRaw('coalesce(sum(cost_logs.cost), 0) as cost')
            ->orderByDesc('requests')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'model' => $r->model,
                'requests' => (int) $r->requests,
                'cost' => round((float) $r->cost, 6),
            ])->all();
    }

    /**
     * Per-period rows for the usage report / CSV. group_by: provider | model | day.
     */
    public function usageRows(string $groupBy = 'provider', ?string $from = null, ?string $to = null): Collection
    {
        $query = $this->base()
            ->when($from, fn (Builder $q) => $q->where('usage_logs.created_at', '>=', $from))
            ->when($to, fn (Builder $q) => $q->where('usage_logs.created_at', '<=', $to))
            ->selectRaw('count(*) as requests')
            ->selectRaw('coalesce(sum(usage_logs.input_tokens + usage_logs.output_tokens), 0) as tokens')
            ->selectRaw('coalesce(sum(cost_logs.cost), 0) as cost');

        return match ($groupBy) {
            'model' => $query->join('models', 'models.id', '=', 'usage_logs.model_id')
                ->groupBy('models.name')->selectRaw('models.name as label')->get(),
            'day' => $query->groupByRaw("date_trunc('day', usage_logs.created_at)")
                ->selectRaw("to_char(date_trunc('day', usage_logs.created_at), 'YYYY-MM-DD') as label")
                ->orderBy('label')->get(),
            default => $query->join('providers', 'providers.id', '=', 'usage_logs.provider_id')
                ->groupBy('providers.name')->selectRaw('providers.name as label')->get(),
        };
    }
}
