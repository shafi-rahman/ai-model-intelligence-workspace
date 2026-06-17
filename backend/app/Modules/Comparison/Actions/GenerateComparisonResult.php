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
use App\Support\MessageAttachments;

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
        // Idempotent claim: only the worker that atomically flips Pending → Streaming
        // proceeds. Closes the at-least-once redelivery window (retry_after expiry,
        // worker crash) where a second worker would re-call — and re-bill — the provider.
        $claimed = ComparisonResult::whereKey($result->id)
            ->where('status', ComparisonResultStatus::Pending->value)
            ->update(['status' => ComparisonResultStatus::Streaming->value]);

        if ($claimed === 0) {
            return; // already processed or in-flight on another worker
        }
        $result->status = ComparisonResultStatus::Streaming;

        $model = $result->model;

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
        $request = new ChatRequest($model->model_key, $this->history($result));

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
        } catch (\Throwable $e) {
            // Safety net: any unexpected error degrades this result to "error"
            // rather than crashing the job (which would leave the run stuck).
            $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);

            $result->update([
                'status' => ComparisonResultStatus::Error,
                'error' => ['code' => 'server', 'message' => 'Generation failed: '.$e->getMessage()],
                'latency_ms' => $latencyMs,
            ]);
        }
    }

    /**
     * This model's own conversation thread: every prior turn's prompt + this model's
     * reply, ending with the current turn's prompt. Lets each model continue its own
     * conversation across turns.
     *
     * @return array<int, Message>
     */
    private function history(ComparisonResult $result): array
    {
        $run = $result->run;
        $modelId = $result->model_id;

        $turns = $run->comparison->runs()
            ->where('created_at', '<=', $run->created_at)
            ->orderBy('created_at')
            ->with(['results' => fn ($q) => $q->where('model_id', $modelId)])
            ->get();

        $messages = [];
        foreach ($turns as $turn) {
            // The turn's prompt plus any reference files (text → text parts, images → vision).
            $parts = MessageAttachments::expand(
                [['type' => 'text', 'text' => (string) $turn->prompt]],
                $turn->attachments,
            );
            $messages[] = new Message('user', $parts);

            if ($turn->id !== $run->id) {
                $prior = $turn->results->first();
                if ($prior && $prior->response) {
                    $messages[] = Message::text('assistant', $prior->response);
                }
            }
        }

        return $messages;
    }
}
