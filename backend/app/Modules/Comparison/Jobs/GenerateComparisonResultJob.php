<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Jobs;

use App\Models\User;
use App\Modules\Comparison\Actions\FinalizeComparisonRun;
use App\Modules\Comparison\Actions\GenerateComparisonResult;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Events\ComparisonCompleted;
use App\Modules\Comparison\Events\ComparisonResultCompleted;
use App\Modules\Comparison\Models\ComparisonResult;
use App\Modules\Organization\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Generates one model's result, then attempts to finalize the run. One job per
 * model → parallelism comes from the 'comparison' queue's workers. Sets tenant
 * context explicitly (no request middleware in a job). Per-model isolation: this
 * job's failure can't abort siblings (errors are caught and recorded).
 */
class GenerateComparisonResultJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $organizationId,
        public string $userId,
        public string $resultId,
    ) {}

    public function handle(
        GenerateComparisonResult $generate,
        FinalizeComparisonRun $finalize,
        TenantContext $tenant,
    ): void {
        $tenant->set($this->organizationId);

        try {
            $user = User::findOrFail($this->userId);
            $result = ComparisonResult::with(['run.comparison', 'model.provider'])->findOrFail($this->resultId);

            // Defence-in-depth: child tables (result/run) carry no tenant global scope,
            // so verify the result really belongs to this job's org before touching it.
            if ($result->run?->comparison?->organization_id !== $this->organizationId) {
                Log::warning('Rejected cross-tenant comparison result job', [
                    'result' => $this->resultId, 'org' => $this->organizationId,
                ]);

                return;
            }

            // Persist + finalize BEFORE broadcasting so a Reverb outage can never
            // leave the DB in a half-finalized state.
            $generate->execute($user, $result);
            $finalized = $finalize->execute($result->run);

            $this->broadcastSafely(function () use ($result, $finalized): void {
                ComparisonResultCompleted::dispatch(
                    $result->run->comparison_id,
                    $result->id,
                    $result->status->value,
                    $result->model_id,
                );

                if ($finalized) {
                    $run = $result->run->fresh();
                    ComparisonCompleted::dispatch($run->comparison_id, $run->id, $run->status->value);
                }
            });
        } finally {
            $tenant->forget();
        }
    }

    /** Live updates are best-effort — never fail the job on a broadcast error. */
    private function broadcastSafely(callable $broadcast): void
    {
        try {
            $broadcast();
        } catch (\Throwable $e) {
            Log::warning('Comparison broadcast failed: '.$e->getMessage());
        }
    }

    /**
     * On hard failure, mark this result errored and finalize the run so it can't
     * hang in "running" forever. (Does NOT fire on SIGKILL/OOM — the scheduled
     * reaper is the backstop for those.)
     */
    public function failed(\Throwable $e): void
    {
        $tenant = app(TenantContext::class);
        $tenant->set($this->organizationId);

        try {
            $result = ComparisonResult::with('run')->find($this->resultId);
            if (! $result) {
                return;
            }

            if (in_array($result->status, [ComparisonResultStatus::Pending, ComparisonResultStatus::Streaming], true)) {
                $result->update([
                    'status' => ComparisonResultStatus::Error,
                    'error' => ['code' => 'server', 'message' => 'Generation job failed.'],
                ]);
            }

            if ($result->run) {
                app(FinalizeComparisonRun::class)->execute($result->run);
            }
        } finally {
            $tenant->forget();
        }
    }
}
