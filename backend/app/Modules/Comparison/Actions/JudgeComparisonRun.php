<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Models\ComparisonRun;
use App\Modules\Comparison\Models\JudgeResult;
use App\Modules\Comparison\Support\JudgeCaller;
use App\Modules\Comparison\Support\JudgeContext;
use App\Modules\Comparison\Support\JudgeRubric;
use Illuminate\Validation\ValidationException;

/**
 * Scores a run's completed results with the judge model (Spec 03). Anonymizes and
 * shuffles responses (bias controls §2), persists a judge_result per response, and
 * sets the run winner unless the top two are within the tie margin (§6).
 */
final class JudgeComparisonRun
{
    public function __construct(
        private readonly JudgeRubric $rubric,
        private readonly JudgeCaller $caller,
    ) {}

    public function execute(User $user, ComparisonRun $run, JudgeContext $judge): void
    {
        $results = $run->results()
            ->where('status', ComparisonResultStatus::Completed->value)
            ->with('model')
            ->get();

        if ($results->count() < 2) {
            throw ValidationException::withMessages([
                'run' => 'At least two completed results are required to judge.',
            ]);
        }

        // Anonymize + randomize order so the judge can't infer or favor a model.
        $shuffled = $results->shuffle()->values();
        $labeled = [];
        $byLetter = [];
        foreach ($shuffled as $i => $result) {
            $letter = chr(65 + $i); // A, B, C…
            $labeled[$letter] = (string) $result->response;
            $byLetter[$letter] = $result;
        }

        $json = $this->caller->callJson(
            $user,
            $judge,
            $this->rubric->scoringMessages($run->comparison->prompt, $labeled),
            $run,
        );

        $weights = $user->currentOrganization?->settings['judge_weights'] ?? JudgeRubric::DEFAULT_WEIGHTS;

        foreach ($json['scores'] ?? [] as $score) {
            $letter = $score['response'] ?? null;
            if (! isset($byLetter[$letter])) {
                continue;
            }
            $result = $byLetter[$letter];

            $metrics = [];
            foreach (JudgeRubric::METRICS as $metric) {
                $metrics[$metric] = max(0, min(100, (int) ($score[$metric] ?? 0)));
            }

            JudgeResult::updateOrCreate(
                ['comparison_result_id' => $result->id, 'judge_model_id' => $judge->model->id],
                [
                    ...$metrics,
                    'rubric_version' => JudgeRubric::VERSION,
                    'overall' => $this->rubric->overall($metrics, $weights),
                    'rationale' => (string) ($score['rationale'] ?? ''),
                    'self_judged' => $judge->model->provider_id === $result->model->provider_id,
                ],
            );
        }

        $this->assignWinner($run, $results->pluck('id')->all(), $judge->model->id);
    }

    /**
     * @param  array<int, string>  $resultIds
     */
    private function assignWinner(ComparisonRun $run, array $resultIds, string $judgeModelId): void
    {
        $ranked = JudgeResult::whereIn('comparison_result_id', $resultIds)
            ->where('judge_model_id', $judgeModelId)
            ->orderByDesc('overall')
            ->get();

        if ($ranked->isEmpty()) {
            return;
        }

        $top = $ranked[0];
        $second = $ranked[1] ?? null;
        $isTie = $second !== null && ($top->overall - $second->overall) <= JudgeRubric::TIE_MARGIN;

        // A clear winner gets recorded; a tie leaves winner null (surfaced as a tie).
        $run->update(['winner_result_id' => $isTie ? null : $top->comparison_result_id]);
    }
}
