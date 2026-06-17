<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Jobs;

use App\Models\User;
use App\Modules\Benchmark\Enums\BenchmarkRunStatus;
use App\Modules\Benchmark\Models\Benchmark;
use App\Modules\Benchmark\Models\BenchmarkRun;
use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Provider\DTOs\Usage;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Reporting\Support\UsageRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Runs every prompt × model in a benchmark, aggregating cost/speed/tokens per model
 * (objective metrics). Sequential — benchmarks favor completeness/history over
 * latency. Per-call usage is logged (feeds Reporting). Sets tenant context.
 */
class RunBenchmarkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $organizationId,
        public string $userId,
        public string $benchmarkId,
        public string $runId,
    ) {}

    public function handle(ProviderDriverFactory $factory, UsageRecorder $usage, TenantContext $tenant): void
    {
        $tenant->set($this->organizationId);

        try {
            $user = User::findOrFail($this->userId);
            $benchmark = Benchmark::findOrFail($this->benchmarkId); // org-scoped (global scope)
            $run = BenchmarkRun::findOrFail($this->runId);

            // benchmark_runs has no tenant scope — tie the run to this org's benchmark.
            if ($run->benchmark_id !== $this->benchmarkId) {
                return;
            }

            // Idempotent claim: only proceed if we flip Queued → Running. Guards
            // against redelivery re-running every prompt × model (and re-billing).
            $claimed = BenchmarkRun::whereKey($this->runId)
                ->where('status', BenchmarkRunStatus::Queued->value)
                ->update(['status' => BenchmarkRunStatus::Running->value]);

            if ($claimed === 0) {
                return; // already running/completed elsewhere
            }

            $prompts = (array) ($benchmark->config['prompts'] ?? []);
            $modelIds = (array) ($benchmark->config['model_ids'] ?? []);
            $results = [];

            foreach ($modelIds as $modelId) {
                $model = AiModel::with('provider')->find($modelId);
                if (! $model) {
                    continue;
                }

                $results[] = $this->runModel($user, $model, $prompts, $factory, $usage, $run);
            }

            $run->update([
                'status' => BenchmarkRunStatus::Completed,
                'results' => $results,
                'ran_at' => now(),
            ]);
        } catch (Throwable $e) {
            BenchmarkRun::whereKey($this->runId)->update(['status' => BenchmarkRunStatus::Failed->value]);
            throw $e;
        } finally {
            $tenant->forget();
        }
    }

    /**
     * @param  array<int, string>  $prompts
     * @return array<string, mixed>
     */
    private function runModel(User $user, AiModel $model, array $prompts, ProviderDriverFactory $factory, UsageRecorder $usage, BenchmarkRun $run): array
    {
        $agg = [
            'model_id' => $model->id,
            'model_name' => $model->name,
            'provider_name' => $model->provider->name,
            'requests' => 0, 'successes' => 0, 'errors' => 0,
            'avg_latency_ms' => 0, 'total_tokens' => 0, 'total_cost' => 0.0,
        ];

        $key = $user->providerKeys()
            ->where('provider_id', $model->provider_id)
            ->where('status', ProviderKeyStatus::Active)
            ->first();

        if (! $key) {
            // No usable key — every prompt counts as an error.
            $agg['requests'] = $agg['errors'] = count($prompts);

            return $agg;
        }

        $driver = $factory->for($model->provider);
        $context = $factory->contextFor($model->provider, $key->encrypted_key);
        $latencySum = 0;

        foreach ($prompts as $prompt) {
            $agg['requests']++;
            $startedAt = microtime(true);
            try {
                $response = $driver->chat(new ChatRequest($model->model_key, [Message::text('user', $prompt)]), $context);
                $latency = (int) ((microtime(true) - $startedAt) * 1000);
                $latencySum += $latency;

                $log = $usage->record($user, $model, $response->usage, $run, $latency)->load('costLog');
                $agg['successes']++;
                $agg['total_tokens'] += $response->usage->inputTokens + $response->usage->outputTokens;
                $agg['total_cost'] += (float) ($log->costLog?->cost ?? 0);
            } catch (ProviderException $e) {
                $latencySum += (int) ((microtime(true) - $startedAt) * 1000);
                $agg['errors']++;
                $usage->record($user, $model, new Usage(0, 0, estimated: true), $run, 0, status: 'error');
            }
        }

        $agg['avg_latency_ms'] = $agg['requests'] > 0 ? (int) round($latencySum / $agg['requests']) : 0;
        $agg['total_cost'] = round($agg['total_cost'], 6);

        return $agg;
    }
}
