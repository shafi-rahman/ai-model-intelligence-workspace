<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Models\ComparisonRun;
use App\Modules\Comparison\Support\JudgeCaller;
use App\Modules\Comparison\Support\JudgeContext;
use App\Modules\Comparison\Support\JudgeRubric;

/**
 * Synthesizes the completed results into a combined answer + shared insights +
 * missing-information report (Spec 03 §7), stored on the run. Reuses the judge
 * model (decision #4). Advisory and kept separate from the ranking.
 */
final class GenerateConsensus
{
    public function __construct(
        private readonly JudgeRubric $rubric,
        private readonly JudgeCaller $caller,
    ) {}

    public function execute(User $user, ComparisonRun $run, JudgeContext $judge): void
    {
        $results = $run->results()
            ->where('status', ComparisonResultStatus::Completed->value)
            ->get();

        if ($results->count() < 2) {
            return;
        }

        $labeled = [];
        foreach ($results->values() as $i => $result) {
            $labeled[chr(65 + $i)] = (string) $result->response;
        }

        $json = $this->caller->callJson(
            $user,
            $judge,
            $this->rubric->consensusMessages($run->comparison->prompt, $labeled),
            $run,
        );

        $run->update([
            'consensus' => [
                'combined_answer' => (string) ($json['combined_answer'] ?? ''),
                'shared_insights' => array_values((array) ($json['shared_insights'] ?? [])),
                'missing_information' => array_values((array) ($json['missing_information'] ?? [])),
                'judge_model_id' => $judge->model->id,
            ],
        ]);
    }
}
