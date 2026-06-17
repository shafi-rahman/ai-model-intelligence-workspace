<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Jobs;

use App\Models\User;
use App\Modules\Comparison\Actions\GenerateConsensus;
use App\Modules\Comparison\Actions\JudgeComparisonRun;
use App\Modules\Comparison\Events\ComparisonJudged;
use App\Modules\Comparison\Models\ComparisonRun;
use App\Modules\Comparison\Support\JudgeModelResolver;
use App\Modules\Organization\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Judges a completed run then generates consensus, reusing one resolved judge
 * context for both (Spec 03 §4). Sets tenant context (no request in a job) and
 * broadcasts completion best-effort.
 */
class JudgeComparisonRunJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $organizationId,
        public string $userId,
        public string $runId,
        public ?string $judgeModelId = null,
    ) {}

    public function handle(
        JudgeModelResolver $resolver,
        JudgeComparisonRun $judge,
        GenerateConsensus $consensus,
        TenantContext $tenant,
    ): void {
        $tenant->set($this->organizationId);

        try {
            $user = User::findOrFail($this->userId);
            $run = ComparisonRun::with('comparison')->findOrFail($this->runId);

            // Child table has no tenant scope — verify ownership before judging.
            if ($run->comparison?->organization_id !== $this->organizationId) {
                Log::warning('Rejected cross-tenant judge job', [
                    'run' => $this->runId, 'org' => $this->organizationId,
                ]);

                return;
            }

            $judgeContext = $resolver->resolve($user, $this->judgeModelId);

            $judge->execute($user, $run, $judgeContext);
            $consensus->execute($user, $run, $judgeContext);

            try {
                ComparisonJudged::dispatch($run->comparison_id, $run->id, $run->fresh()->winner_result_id);
            } catch (\Throwable $e) {
                Log::warning('Comparison judged broadcast failed: '.$e->getMessage());
            }
        } finally {
            $tenant->forget();
        }
    }
}
