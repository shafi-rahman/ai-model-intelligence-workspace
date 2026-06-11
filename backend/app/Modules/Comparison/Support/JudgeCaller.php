<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Support;

use App\Models\User;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Reporting\Support\UsageRecorder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Calls the judge model deterministically (temperature 0, Spec 03 §5), logs the
 * usage like any other call (§8), and returns parsed JSON — retrying once if the
 * model returns unparseable output.
 */
final class JudgeCaller
{
    public function __construct(
        private readonly JudgeRubric $rubric,
        private readonly UsageRecorder $usage,
    ) {}

    /**
     * @param  array<int, Message>  $messages
     * @return array<string, mixed>
     */
    public function callJson(User $user, JudgeContext $judge, array $messages, Model $source): array
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $startedAt = microtime(true);
            $response = $judge->driver->chat(
                new ChatRequest($judge->model->model_key, $messages, temperature: 0.0),
                $judge->providerContext,
            );
            $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);

            $this->usage->record($user, $judge->model, $response->usage, $source, $latencyMs);

            $parsed = $this->rubric->parseJson($response->text);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        throw new RuntimeException('Judge model did not return valid JSON.');
    }
}
