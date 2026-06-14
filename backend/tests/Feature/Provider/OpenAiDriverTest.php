<?php

declare(strict_types=1);

namespace Tests\Feature\Provider;

use App\Modules\Provider\Contracts\ProviderContext;
use App\Modules\Provider\Drivers\OpenAiDriver;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\EmbeddingRequest;
use App\Modules\Provider\DTOs\ImageRequest;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Provider\Enums\ErrorCode;
use App\Modules\Provider\Enums\StreamChunkType;
use App\Modules\Provider\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiDriverTest extends TestCase
{
    private OpenAiDriver $driver;

    private ProviderContext $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->driver = new OpenAiDriver;
        $this->ctx = new ProviderContext(apiKey: 'sk-test', organizationId: 'org', baseUrl: 'https://api.openai.com/v1');
    }

    public function test_models_maps_discovery_response(): void
    {
        Http::fake(['*/models' => Http::response(['data' => [
            ['id' => 'gpt-4o', 'owned_by' => 'openai'],
            ['id' => 'gpt-4o-mini', 'owned_by' => 'openai'],
        ]])]);

        $models = $this->driver->models($this->ctx);

        $this->assertCount(2, $models);
        $this->assertSame('gpt-4o', $models[0]->modelKey);
    }

    public function test_chat_maps_response_and_usage(): void
    {
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hello there'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5],
        ])]);

        $res = $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')]), $this->ctx);

        $this->assertSame('Hello there', $res->text);
        $this->assertSame('stop', $res->finishReason);
        $this->assertSame(12, $res->usage->inputTokens);
        $this->assertSame(5, $res->usage->outputTokens);
    }

    public function test_chat_normalizes_array_content(): void
    {
        // Some multimodal/omni models return content as typed parts, not a string.
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => [
                ['type' => 'text', 'text' => 'print("Hello")'],
            ]], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 4],
        ])]);

        $res = $this->driver->chat(new ChatRequest('nemotron-omni', [Message::text('user', 'hi')]), $this->ctx);

        $this->assertSame('print("Hello")', $res->text);
    }

    public function test_chat_wraps_connection_failure_as_timeout_error(): void
    {
        // DNS failure / connect timeout must become a normalized ProviderException
        // (not a raw ConnectionException that would crash the queue job).
        Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

        try {
            $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')]), $this->ctx);
            $this->fail('Expected ProviderException.');
        } catch (ProviderException $e) {
            $this->assertSame(ErrorCode::Timeout, $e->error->code);
            $this->assertTrue($e->error->code->isRetryable());
        }
    }

    public function test_chat_unwraps_parts_array_returned_as_a_string(): void
    {
        // Some omni models emit the parts array as a literal JSON string.
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => '[{"type": "text", "text": "12"}]'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
        ])]);

        $res = $this->driver->chat(new ChatRequest('nemotron-omni', [Message::text('user', 'hi')]), $this->ctx);

        $this->assertSame('12', $res->text);
    }

    public function test_plain_text_message_sends_string_content(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'x'], 'finish_reason' => 'stop']], 'usage' => []])]);

        $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')], temperature: 0.0), $this->ctx);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $body['messages'][0]['content'] === 'hi'
                && $body['temperature'] === 0.0;
        });
    }

    public function test_image_part_builds_multimodal_payload(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'x'], 'finish_reason' => 'stop']], 'usage' => []])]);

        $message = new Message('user', [
            ['type' => 'text', 'text' => 'describe'],
            ['type' => 'image', 'url' => 'https://img/x.png'],
        ]);
        $this->driver->vision(new ChatRequest('gpt-4o', [$message]), $this->ctx);

        Http::assertSent(function ($request) {
            $content = $request->data()['messages'][0]['content'];

            return is_array($content)
                && $content[0]['type'] === 'text'
                && $content[1]['type'] === 'image_url'
                && $content[1]['image_url']['url'] === 'https://img/x.png';
        });
    }

    public function test_auth_error_maps_to_provider_exception(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'bad key', 'code' => 'invalid_api_key']], 401)]);

        try {
            $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')]), $this->ctx);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ErrorCode::Auth, $e->error->code);
            $this->assertFalse($e->error->retryable());
        }
    }

    public function test_rate_limit_error_is_retryable(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'slow down']], 429)]);

        try {
            $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')]), $this->ctx);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ErrorCode::RateLimit, $e->error->code);
            $this->assertTrue($e->error->retryable());
        }
    }

    public function test_context_length_error_is_mapped(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'too long', 'code' => 'context_length_exceeded']], 400)]);

        try {
            $this->driver->chat(new ChatRequest('gpt-4o', [Message::text('user', 'hi')]), $this->ctx);
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(ErrorCode::ContextLength, $e->error->code);
        }
    }

    public function test_stream_yields_ordered_chunks(): void
    {
        // Buffered generation emitted as stream events: start → delta(full) → usage → done.
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hello'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 2],
        ])]);

        $chunks = iterator_to_array($this->driver->stream(new ChatRequest('gpt-4o', [Message::text('user', 'hi')], stream: true), $this->ctx));

        $types = array_map(fn ($c) => $c->type, $chunks);
        $this->assertSame(StreamChunkType::Start, $types[0]);
        $this->assertSame(StreamChunkType::Done, end($types));

        $text = implode('', array_map(
            fn ($c) => $c->deltaText ?? '',
            array_filter($chunks, fn ($c) => $c->type === StreamChunkType::Delta),
        ));
        $this->assertSame('Hello', $text);

        $usageChunk = collect($chunks)->firstWhere(fn ($c) => $c->type === StreamChunkType::Usage);
        $this->assertSame(3, $usageChunk->usage->inputTokens);
    }

    public function test_embeddings_and_image_generation_map(): void
    {
        Http::fake([
            '*/embeddings' => Http::response(['data' => [['embedding' => [0.1, 0.2]]], 'usage' => ['prompt_tokens' => 4]]),
            '*/images/generations' => Http::response(['data' => [['url' => 'https://img/out.png']]]),
        ]);

        $emb = $this->driver->embeddings(new EmbeddingRequest('text-embedding-3-small', ['hello']), $this->ctx);
        $this->assertSame([0.1, 0.2], $emb->embeddings[0]);
        $this->assertSame(4, $emb->usage->inputTokens);

        $img = $this->driver->imageGenerate(new ImageRequest('gpt-image-1', 'a cat'), $this->ctx);
        $this->assertSame('https://img/out.png', $img->images[0]);
    }
}
