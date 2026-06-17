<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Benchmark\Enums\BenchmarkRunStatus;
use App\Modules\Benchmark\Models\BenchmarkRun;
use App\Modules\Comparison\Actions\FinalizeComparisonRun;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Enums\ComparisonRunStatus;
use App\Modules\Comparison\Models\ComparisonRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Backstop for jobs that died without running failed() (SIGKILL / OOM / timeout
 * escalation): finds runs stuck in a non-terminal state past a TTL, marks their
 * lingering results errored, and finalizes them. Scheduled in bootstrap/app.php.
 */
class ReapStuckRuns extends Command
{
    protected $signature = 'amiw:reap-stuck-runs {--ttl=900 : Seconds a run may stay non-terminal before being reaped}';

    protected $description = 'Fail and finalize comparison/benchmark runs stuck past a TTL.';

    public function handle(FinalizeComparisonRun $finalize): int
    {
        $cutoff = now()->subSeconds((int) $this->option('ttl'));
        $reaped = 0;

        // Comparison runs stuck in Queued/Running (child tables carry no tenant
        // scope, so this query naturally spans all orgs).
        ComparisonRun::whereIn('status', [ComparisonRunStatus::Queued->value, ComparisonRunStatus::Running->value])
            ->where('created_at', '<', $cutoff)
            ->each(function (ComparisonRun $run) use ($finalize, &$reaped): void {
                $run->results()
                    ->whereIn('status', [ComparisonResultStatus::Pending->value, ComparisonResultStatus::Streaming->value])
                    ->update([
                        'status' => ComparisonResultStatus::Error->value,
                        'error' => json_encode(['code' => 'timeout', 'message' => 'Reaped: result never completed.']),
                    ]);

                $finalize->execute($run);
                $reaped++;
            });

        // Benchmark runs stuck in Queued/Running.
        $benchmarks = BenchmarkRun::whereIn('status', [BenchmarkRunStatus::Queued->value, BenchmarkRunStatus::Running->value])
            ->where('created_at', '<', $cutoff)
            ->update(['status' => BenchmarkRunStatus::Failed->value]);

        if ($reaped > 0 || $benchmarks > 0) {
            Log::warning('amiw.reap-stuck-runs', ['comparison_runs' => $reaped, 'benchmark_runs' => $benchmarks]);
        }

        $this->info("Reaped {$reaped} comparison run(s) and {$benchmarks} benchmark run(s).");

        return self::SUCCESS;
    }
}
