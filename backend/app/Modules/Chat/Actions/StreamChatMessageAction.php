<?php

declare(strict_types=1);

namespace App\Modules\Chat\Actions;

use App\Models\User;
use App\Modules\Chat\Events\ResponseChunkReceived;
use App\Modules\Chat\Events\ResponseCompleted;
use App\Modules\Chat\Events\ResponseStarted;
use App\Modules\Chat\Models\Chat;
use App\Modules\Chat\Models\Message;
use App\Modules\Chat\Support\ChatProviderResolver;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\Usage;
use App\Modules\Provider\Enums\StreamChunkType;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Reporting\Support\UsageRecorder;
use Illuminate\Support\Facades\Log;

/**
 * Streaming send: persist the user message, create an empty assistant message,
 * then stream deltas — broadcasting ResponseStarted → ResponseChunkReceived* →
 * ResponseCompleted over Reverb (PRD §13) — and finally persist the assembled
 * text + usage/cost. Designed to run inside StreamChatResponseJob.
 */
final class StreamChatMessageAction
{
    public function __construct(
        private readonly ChatProviderResolver $resolver,
        private readonly UsageRecorder $usage,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $parts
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
        // Build history BEFORE the empty assistant placeholder so it isn't sent.
        $request = new ChatRequest($resolved['model']->model_key, $this->resolver->history($chat), stream: true);

        $assistant = $chat->messages()->create([
            'role' => 'assistant',
            'content' => [['type' => 'text', 'text' => '']],
        ]);

        // Live updates are best-effort; once Reverb is unreachable, stop trying
        // (avoids log spam) — the reply is still persisted for the polling fallback.
        $canBroadcast = true;
        $broadcast = function (callable $event) use (&$canBroadcast): void {
            if (! $canBroadcast) {
                return;
            }
            try {
                $event();
            } catch (\Throwable $e) {
                $canBroadcast = false;
                Log::warning('Chat broadcast failed (continuing without live updates): '.$e->getMessage());
            }
        };

        $modelKey = $resolved['model']->model_key;
        $startedAt = microtime(true);
        $prompt = collect($parts)->pluck('text')->filter()->implode(' ');
        // NB: never log prompt/response content — it's user-confidential (PII / IP).
        Log::info('chat.stream.start', [
            'chat' => $chat->id, 'user' => $user->id, 'model' => $modelKey,
            'query_chars' => mb_strlen($prompt), 'attachments' => count($attachments),
        ]);

        $broadcast(fn () => ResponseStarted::dispatch($chat->id, $assistant->id));

        $text = '';
        $usage = null;
        $index = 0;

        try {
            foreach ($resolved['driver']->stream($request, $resolved['context']) as $chunk) {
                if ($chunk->type === StreamChunkType::Delta && $chunk->deltaText !== null) {
                    $text .= $chunk->deltaText;
                    $delta = $chunk->deltaText;
                    $i = $index++;
                    $broadcast(fn () => ResponseChunkReceived::dispatch($chat->id, $assistant->id, $delta, $i));
                } elseif ($chunk->type === StreamChunkType::Usage && $chunk->usage !== null) {
                    $usage = $chunk->usage;
                }
            }
        } catch (\Throwable $e) {
            // Surface provider/transport failures to the chat instead of spinning
            // forever. output_tokens=0 lets the SPA's polling treat it as "done".
            $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);
            $message = $e instanceof ProviderException ? $e->error->message : 'Could not reach the model provider.';
            Log::warning('chat.stream.failed', [
                'chat' => $chat->id, 'model' => $modelKey, 'latency_ms' => $latencyMs,
                'error' => $e->getMessage(),
            ]);

            $assistant->update([
                'content' => [['type' => 'text', 'text' => "⚠️ {$message}"]],
                'output_tokens' => 0,
                'latency_ms' => $latencyMs,
            ]);
            $broadcast(fn () => ResponseCompleted::dispatch($chat->id, $assistant->id, "⚠️ {$message}", 0, 0));

            return $assistant;
        }

        $latencyMs = (int) ((microtime(true) - $startedAt) * 1000);
        $usage ??= new Usage(0, 0, estimated: true);

        // Persist the full reply + usage BEFORE the final broadcast, so a Reverb
        // outage can never lose the answer (the SPA polling fallback will find it).
        $assistant->update([
            'content' => [['type' => 'text', 'text' => $text]],
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'latency_ms' => $latencyMs,
        ]);

        $log = $this->usage->record($user, $resolved['model'], $usage, $assistant, $latencyMs);
        $assistant->update(['usage_log_id' => $log->id]);

        Log::info('chat.stream.completed', [
            'chat' => $chat->id, 'model' => $modelKey, 'latency_ms' => $latencyMs,
            'input_tokens' => $usage->inputTokens, 'output_tokens' => $usage->outputTokens,
            'response_chars' => mb_strlen($text),
        ]);

        $broadcast(fn () => ResponseCompleted::dispatch($chat->id, $assistant->id, $text, $usage->inputTokens, $usage->outputTokens));

        return $assistant;
    }
}
