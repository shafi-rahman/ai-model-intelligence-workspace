<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Models\ComparisonResult;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Provider\DTOs\Usage;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Reporting\Support\UsageRecorder;

/**
 * Generates one model's answer for a comparison result. Never throws — a provider
 * failure is recorded as an error result so sibling models are unaffected (Spec 02
 * §5: a failed model degrades the run to "partial", it is not substituted).
 */
final class GenerateComparisonResult
{
    public function __construct(
        private readonly ProviderDriverFactory $factory,
        private readonly UsageRecorder $usage,
    ) {}

    public function execute(User $user, ComparisonResult $result): void
    {
        $model = $result->model;
        $prompt = $result->run->comparison->prompt;

        $key = $user->providerKeys()
            ->where('provider_id', $model->provider_id)
            ->where('status', ProviderKeyStatus::Active)
            ->first();

        if (! $key) {
            $result->update([
                'status' => ComparisonResultStatus::Error,
                'error' => ['code' => 'auth', 'message' => 'No active API key for this model\'s provider.'],
            ]);

            return;
        }

        $driver = $this->factory->for($model->provider);
        $context = $this->factory->contextFor($model->provider, $key->encrypted_key);
        $request = new ChatRequest($model->model_key, [Message::text('user', $prompt)]);

        $startedAt = microtime(true);
        try {
            $response = $driver->chat($request, $context);
            $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);

            $log = $this->usage->record($user, $model, $response->usage, $result, $latencyMs)->load('costLog');

            $result->update([
                'status' => ComparisonResultStatus::Completed,
                'response' => $response->text,
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
                'latency_ms' => $latencyMs,
                'cost' => $log->costLog?->cost,
            ]);
        } catch (ProviderException $e) {
            $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);
            $this->usage->record($user, $model, new Usage(0, 0, estimated: true), $result, $latencyMs, status: 'error');

            $result->update([
                'status' => ComparisonResultStatus::Error,
                'error' => ['code' => $e->error->code->value, 'message' => $e->error->message],
                'latency_ms' => $latencyMs,
            ]);
        }
    }
}
