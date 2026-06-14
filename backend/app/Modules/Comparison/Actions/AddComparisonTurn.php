<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Enums\ComparisonRunStatus;
use App\Modules\Comparison\Jobs\GenerateComparisonResultJob;
use App\Modules\Comparison\Models\Comparison;
use App\Modules\Comparison\Models\ComparisonRun;

/**
 * Adds one conversation turn: a new run for the comparison's models with the given
 * prompt, a pending result per model, and a generation job per model. Each model is
 * fed its own running thread (see GenerateComparisonResult).
 */
final class AddComparisonTurn
{
    /**
     * @param  array<int, array<string, mixed>>  $attachments  reference files
     */
    public function execute(User $user, Comparison $comparison, string $prompt, array $attachments = []): ComparisonRun
    {
        $run = $comparison->runs()->create([
            'prompt' => $prompt,
            'attachments' => $attachments ?: null,
            'status' => ComparisonRunStatus::Running,
            'started_at' => now(),
        ]);

        // Create all results before dispatching so a fast job can't finalize early.
        $results = collect($comparison->model_ids)->map(fn (string $modelId) => $run->results()->create([
            'model_id' => $modelId,
            'status' => ComparisonResultStatus::Pending,
        ]));

        foreach ($results as $result) {
            GenerateComparisonResultJob::dispatch($comparison->organization_id, $user->id, $result->id)
                ->onQueue('comparison');
        }

        return $run;
    }
}
