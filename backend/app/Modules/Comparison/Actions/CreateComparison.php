<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Enums\ComparisonRunStatus;
use App\Modules\Comparison\Jobs\GenerateComparisonResultJob;
use App\Modules\Comparison\Models\Comparison;

/**
 * Creates a comparison + its first run with a pending result per model, then fans
 * out one generation job per model onto the 'comparison' queue.
 */
final class CreateComparison
{
    /**
     * @param  array{prompt: string, model_ids: array<int, string>, title?: string|null, project_id?: string|null}  $data
     */
    public function execute(User $user, array $data): Comparison
    {
        $comparison = Comparison::create([
            'created_by' => $user->id,
            'title' => $data['title'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'prompt' => $data['prompt'],
            'model_ids' => array_values($data['model_ids']),
        ]);

        $run = $comparison->runs()->create([
            'status' => ComparisonRunStatus::Running,
            'started_at' => now(),
        ]);

        // Create ALL results first so a fast job can't finalize the run before its
        // siblings exist, then fan out one job per result.
        $results = collect($data['model_ids'])->map(fn (string $modelId) => $run->results()->create([
            'model_id' => $modelId,
            'status' => ComparisonResultStatus::Pending,
        ]));

        foreach ($results as $result) {
            GenerateComparisonResultJob::dispatch($comparison->organization_id, $user->id, $result->id)
                ->onQueue('comparison');
        }

        return $comparison->load('latestRun.results.model.provider');
    }
}
