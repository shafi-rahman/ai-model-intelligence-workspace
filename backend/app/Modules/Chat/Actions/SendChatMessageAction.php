<?php

declare(strict_types=1);

namespace App\Modules\Chat\Actions;

use App\Models\User;
use App\Modules\Chat\Models\Chat;
use App\Modules\Chat\Models\Message;
use App\Modules\Chat\Support\ChatProviderResolver;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Reporting\Support\UsageRecorder;

/**
 * Non-streaming send: persist the user message, call the provider, persist the
 * assistant reply, and record usage + cost. Returns the assistant Message.
 */
final class SendChatMessageAction
{
    public function __construct(
        private readonly ChatProviderResolver $resolver,
        private readonly UsageRecorder $usage,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $parts  multi-part user content
     * @param  array<int, array<string, mixed>>  $attachments  reference files
     */
    public function execute(User $user, Chat $chat, array $parts, array $attachments = []): Message
    {
        $chat->messages()->create([
            'role' => 'user',
            'content' => $parts,
            'attachments' => $attachments ?: null,
        ]);

        $resolved = $this->resolver->resolve($user, $chat);
        $request = new ChatRequest($resolved['model']->model_key, $this->resolver->history($chat));

        $startedAt = microtime(true);
        $response = $resolved['driver']->chat($request, $resolved['context']);
        $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);

        $assistant = $chat->messages()->create([
            'role' => 'assistant',
            'content' => [['type' => 'text', 'text' => $response->text]],
            'input_tokens' => $response->usage->inputTokens,
            'output_tokens' => $response->usage->outputTokens,
            'latency_ms' => $latencyMs,
        ]);

        $log = $this->usage->record($user, $resolved['model'], $response->usage, $assistant, $latencyMs);
        $assistant->update(['usage_log_id' => $log->id]);

        return $assistant;
    }
}
