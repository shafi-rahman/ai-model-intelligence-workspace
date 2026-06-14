<?php

declare(strict_types=1);

namespace App\Modules\Provider\Drivers;

use App\Modules\Provider\Contracts\ProviderContext;
use App\Modules\Provider\Contracts\ProviderDriver;
use App\Modules\Provider\DTOs\Capabilities;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\ChatResponse;
use App\Modules\Provider\DTOs\EmbeddingRequest;
use App\Modules\Provider\DTOs\EmbeddingResponse;
use App\Modules\Provider\DTOs\ImageRequest;
use App\Modules\Provider\DTOs\ImageResponse;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Provider\DTOs\ModelInfo;
use App\Modules\Provider\DTOs\NormalizedError;
use App\Modules\Provider\DTOs\StreamChunk;
use App\Modules\Provider\DTOs\Usage;
use App\Modules\Provider\Enums\ErrorCode;
use App\Modules\Provider\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OpenAI driver (also the template for OpenAI-compatible providers). Implements
 * the Spec 02 ProviderDriver contract and normalizes requests, responses,
 * streaming, and errors.
 */
class OpenAiDriver implements ProviderDriver
{
    private const DEFAULT_BASE_URL = 'https://api.openai.com/v1';

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            chat: true, stream: true, embeddings: true,
            imageGenerate: true, vision: true, functionCalling: true,
        );
    }

    /** @return array<int, ModelInfo> */
    public function models(ProviderContext $ctx): array
    {
        $response = $this->client($ctx)->get('/models');
        $this->throwIfError($response);

        return array_map(
            fn (array $m): ModelInfo => new ModelInfo(
                modelKey: $m['id'],
                name: $m['id'],
                raw: $m,
            ),
            $response->json('data', []),
        );
    }

    public function chat(ChatRequest $req, ProviderContext $ctx): ChatResponse
    {
        $startedAt = microtime(true);
        Log::info('provider.request', ['model' => $req->modelKey, 'base_url' => $ctx->baseUrl, 'endpoint' => '/chat/completions']);

        try {
            $response = $this->client($ctx)->post('/chat/completions', $this->chatPayload($req));
        } catch (ConnectionException $e) {
            // DNS failure / connect timeout / read timeout — normalize so callers
            // record a clean error result instead of crashing the queue job.
            Log::warning('provider.error', [
                'model' => $req->modelKey, 'ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => $e->getMessage(),
            ]);
            throw new ProviderException(new NormalizedError(
                code: ErrorCode::Timeout,
                message: 'Could not reach the provider at '.($ctx->baseUrl ?? self::DEFAULT_BASE_URL).' (network/timeout).',
                raw: ['detail' => $e->getMessage()],
            ));
        } catch (\Throwable $e) {
            Log::warning('provider.error', [
                'model' => $req->modelKey, 'ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        Log::info('provider.response', [
            'model' => $req->modelKey, 'status' => $response->status(),
            'ms' => (int) ((microtime(true) - $startedAt) * 1000),
        ]);
        $this->throwIfError($response);

        $choice = $response->json('choices.0', []);
        $usage = $response->json('usage', []);

        return new ChatResponse(
            text: $this->contentToText($choice['message']['content'] ?? ''),
            finishReason: $this->mapFinishReason($choice['finish_reason'] ?? 'stop'),
            usage: new Usage(
                inputTokens: (int) ($usage['prompt_tokens'] ?? 0),
                outputTokens: (int) ($usage['completion_tokens'] ?? 0),
            ),
            toolCalls: $choice['message']['tool_calls'] ?? [],
            raw: $response->json() ?? [],
        );
    }

    public function vision(ChatRequest $req, ProviderContext $ctx): ChatResponse
    {
        // Vision is chat with image parts; mapping handles the multimodal payload.
        return $this->chat($req, $ctx);
    }

    /**
     * Emits the reply as StreamChunk events. Uses a buffered (curl) request — true
     * incremental SSE depends on the host's HTTP stream transport (Guzzle stream
     * mode), which isn't reliable everywhere; the buffered path works universally and
     * keeps the StreamChunk contract so real SSE can be slotted in per-environment.
     *
     * @return iterable<StreamChunk>
     */
    public function stream(ChatRequest $req, ProviderContext $ctx): iterable
    {
        yield StreamChunk::start();

        $response = $this->chat($req, $ctx);

        if ($response->text !== '') {
            yield StreamChunk::delta($response->text);
        }
        yield StreamChunk::usage($response->usage);
        yield StreamChunk::done();
    }

    public function embeddings(EmbeddingRequest $req, ProviderContext $ctx): EmbeddingResponse
    {
        $response = $this->client($ctx)->post('/embeddings', [
            'model' => $req->modelKey,
            'input' => $req->input,
        ]);
        $this->throwIfError($response);

        $vectors = array_map(
            static fn (array $d): array => $d['embedding'],
            $response->json('data', []),
        );

        return new EmbeddingResponse(
            embeddings: $vectors,
            usage: new Usage(
                inputTokens: (int) $response->json('usage.prompt_tokens', 0),
                outputTokens: 0,
            ),
        );
    }

    public function imageGenerate(ImageRequest $req, ProviderContext $ctx): ImageResponse
    {
        $response = $this->client($ctx)->post('/images/generations', [
            'model' => $req->modelKey,
            'prompt' => $req->prompt,
            'n' => $req->n,
            'size' => $req->size,
        ]);
        $this->throwIfError($response);

        $images = array_map(
            static fn (array $d): string => $d['url'] ?? $d['b64_json'] ?? '',
            $response->json('data', []),
        );

        return new ImageResponse(images: $images, raw: $response->json() ?? []);
    }

    private function client(ProviderContext $ctx): PendingRequest
    {
        return Http::baseUrl($ctx->baseUrl ?? self::DEFAULT_BASE_URL)
            ->withToken($ctx->apiKey)
            ->timeout($ctx->timeoutSeconds)
            ->acceptJson();
    }

    /**
     * @return array<string, mixed>
     */
    private function chatPayload(ChatRequest $req): array
    {
        $payload = [
            'model' => $req->modelKey,
            'messages' => array_map($this->mapMessage(...), $req->messages),
        ];

        if ($req->temperature !== null) {
            $payload['temperature'] = $req->temperature;
        }
        if ($req->maxTokens !== null) {
            $payload['max_tokens'] = $req->maxTokens;
        }
        if (! empty($req->tools)) {
            $payload['tools'] = $req->tools;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMessage(Message $message): array
    {
        $allText = array_all($message->parts, static fn (array $p): bool => ($p['type'] ?? null) === 'text');

        // Plain text → string content; otherwise OpenAI's multimodal array form.
        if ($allText) {
            $content = implode("\n", array_map(static fn (array $p): string => $p['text'] ?? '', $message->parts));

            return ['role' => $message->role, 'content' => $content];
        }

        $content = array_map(static function (array $part): array {
            return match ($part['type'] ?? 'text') {
                'image' => ['type' => 'image_url', 'image_url' => ['url' => $part['url'] ?? '']],
                default => ['type' => 'text', 'text' => $part['text'] ?? ''],
            };
        }, $message->parts);

        return ['role' => $message->role, 'content' => $content];
    }

    /**
     * Normalize assistant content to plain text. Most providers return a string, but
     * some (e.g. multimodal/omni models) return an array of typed parts.
     */
    private function contentToText(mixed $content): string
    {
        // A string that is itself a parts-array JSON (some omni models emit this).
        if (is_string($content)) {
            $trimmed = trim($content);
            if (str_starts_with($trimmed, '[{')) {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded) && isset($decoded[0]['type'])) {
                    return $this->partsToText($decoded);
                }
            }

            return $content;
        }

        if (is_array($content)) {
            return $this->partsToText($content);
        }

        return '';
    }

    /** @param  array<int, mixed>  $parts */
    private function partsToText(array $parts): string
    {
        return collect($parts)
            ->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (is_string($part) ? $part : ''))
            ->implode('');
    }

    private function mapFinishReason(string $reason): string
    {
        return match ($reason) {
            'stop' => 'stop',
            'length' => 'length',
            'tool_calls', 'function_call' => 'tool_call',
            'content_filter' => 'content_filter',
            default => 'stop',
        };
    }

    private function throwIfError(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $body = $response->json() ?? [];
        $providerCode = $body['error']['code'] ?? null;
        $message = $body['error']['message'] ?? ('HTTP '.$status);

        $code = match (true) {
            $status === 401 || $status === 403 => ErrorCode::Auth,
            $status === 429 => ErrorCode::RateLimit,
            $status === 408 => ErrorCode::Timeout,
            $status === 400 && $providerCode === 'context_length_exceeded' => ErrorCode::ContextLength,
            $status === 400 || $status === 404 || $status === 422 => ErrorCode::BadRequest,
            $status >= 500 => ErrorCode::Server,
            default => ErrorCode::Server,
        };

        throw new ProviderException(new NormalizedError(
            code: $code,
            message: $message,
            providerCode: is_string($providerCode) ? $providerCode : null,
            raw: $body,
        ));
    }
}
