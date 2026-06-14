<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\User;
use App\Modules\Chat\Actions\StreamChatMessageAction;
use App\Modules\Chat\Events\ResponseChunkReceived;
use App\Modules\Chat\Events\ResponseCompleted;
use App\Modules\Chat\Events\ResponseStarted;
use App\Modules\Chat\Jobs\StreamChatResponseJob;
use App\Modules\Chat\Models\Chat;
use App\Modules\Chat\Models\Message;
use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use App\Modules\Provider\Models\ProviderKey;
use App\Modules\Reporting\Models\CostLog;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ChatWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    /**
     * Register, add an OpenAI key, and create a priced model.
     *
     * @return array{token: string, user: User, modelId: string, orgId: string}
     */
    private function setupTenant(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');
        $user = User::where('email', $email)->firstOrFail();

        $openaiId = (string) Provider::where('key', 'openai')->value('id');
        $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $openaiId, 'label' => 'k', 'key' => 'sk-validkey1',
        ])->assertCreated();

        $model = AiModel::create([
            'provider_id' => $openaiId, 'model_key' => 'gpt-4o', 'name' => 'gpt-4o',
            'input_price' => 0.005, 'output_price' => 0.015,
        ]);

        return ['token' => $token, 'user' => $user, 'modelId' => $model->id, 'orgId' => $user->current_organization_id];
    }

    public function test_sync_models_discovers_and_persists(): void
    {
        Http::fake(['*/models' => Http::response(['data' => [['id' => 'gpt-4o'], ['id' => 'gpt-4o-mini']]])]);
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => 'sync@amiw.test',
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');
        $openaiId = (string) Provider::where('key', 'openai')->value('id');
        $keyId = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $openaiId, 'label' => 'k', 'key' => 'sk-validkey1',
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/provider-keys/{$keyId}/sync-models")
            ->assertOk()->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('models', ['provider_id' => $openaiId, 'model_key' => 'gpt-4o']);
        $this->withToken($token)->getJson('/api/v1/models')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_create_list_and_show_chat(): void
    {
        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('chat@amiw.test');

        $chatId = $this->withToken($token)->postJson('/api/v1/chats', [
            'title' => 'First chat', 'model_id' => $modelId,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->getJson('/api/v1/chats')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/v1/chats/{$chatId}")
            ->assertOk()->assertJsonPath('data.title', 'First chat');
    }

    public function test_send_message_persists_reply_and_records_usage_and_cost(): void
    {
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hi back!'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ])]);

        ['token' => $token, 'modelId' => $modelId, 'user' => $user] = $this->setupTenant('send@amiw.test');
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages", ['message' => 'hello'])
            ->assertCreated()
            ->assertJsonPath('data.role', 'assistant')
            ->assertJsonPath('data.content.0.text', 'Hi back!')
            ->assertJsonPath('data.output_tokens', 50);

        // user + assistant persisted
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('usage_logs', ['user_id' => $user->id, 'input_tokens' => 100, 'output_tokens' => 50]);

        // cost = (100/1000)*0.005 + (50/1000)*0.015 = 0.00125
        $this->assertEqualsWithDelta(0.00125, (float) CostLog::first()->cost, 0.0000001);
    }

    public function test_send_message_with_reference_files_forwards_them_to_the_provider(): void
    {
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Reviewed.'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ])]);

        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('files@amiw.test');
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages", [
            'message' => 'Review these.',
            'attachments' => [
                ['name' => 'notes.txt', 'kind' => 'text', 'mime' => 'text/plain', 'text' => 'SECRET_REFERENCE_CONTENT'],
                ['name' => 'shot.png', 'kind' => 'image', 'mime' => 'image/png', 'url' => 'data:image/png;base64,AAAA'],
            ],
        ])->assertCreated();

        // The provider request must contain the file text and the image part.
        Http::assertSent(function ($request) {
            $content = $request->data()['messages'][0]['content'] ?? null;
            $parts = is_array($content) ? $content : [];
            $hasText = collect($parts)->contains(fn ($p) => ($p['type'] ?? '') === 'text' && str_contains($p['text'] ?? '', 'SECRET_REFERENCE_CONTENT'));
            $hasImage = collect($parts)->contains(fn ($p) => ($p['type'] ?? '') === 'image_url');

            return $hasText && $hasImage;
        });

        // The stored user message keeps only the typed text in content; files live in attachments.
        $userMsg = Message::where('role', 'user')->firstOrFail();
        $this->assertSame('Review these.', $userMsg->content[0]['text']);
        $this->assertCount(2, $userMsg->attachments);

        // The display resource exposes lightweight metadata only (no file bodies).
        $res = $this->withToken($token)->getJson("/api/v1/chats/{$chatId}")->assertOk();
        $atts = collect($res->json('data.messages'))->firstWhere('role', 'user')['attachments'];
        $this->assertSame(['notes.txt', 'shot.png'], collect($atts)->pluck('name')->all());
        $this->assertArrayNotHasKey('text', $atts[0]);
    }

    public function test_message_requires_text_or_attachment(): void
    {
        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('empty@amiw.test');
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages", [])
            ->assertStatus(422)->assertJsonValidationErrorFor('message');
    }

    public function test_send_message_without_key_returns_422(): void
    {
        ['token' => $token, 'modelId' => $modelId, 'user' => $user] = $this->setupTenant('nokey@amiw.test');
        // Remove the user's keys.
        $user->providerKeys()->withoutGlobalScopes()->delete();

        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages", ['message' => 'hi'])
            ->assertStatus(422);
    }

    public function test_send_message_maps_provider_error_to_502(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'bad key']], 401)]);
        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('err@amiw.test');
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages", ['message' => 'hi'])
            ->assertStatus(502)->assertJsonPath('code', 'auth');
    }

    public function test_streaming_action_broadcasts_ordered_events_and_persists(): void
    {
        Event::fake([ResponseStarted::class, ResponseChunkReceived::class, ResponseCompleted::class]);
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Hello'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 7, 'completion_tokens' => 3],
        ])]);

        ['user' => $user, 'modelId' => $modelId, 'orgId' => $orgId] = $this->setupTenant('stream@amiw.test');

        // Streaming runs in a job; emulate it by setting tenant context + creating the chat.
        app(TenantContext::class)->set($orgId);
        $chat = Chat::create(['created_by' => $user->id, 'model_id' => $modelId, 'title' => 'S']);

        app(StreamChatMessageAction::class)->execute($user, $chat, [['type' => 'text', 'text' => 'hi']]);

        Event::assertDispatched(ResponseStarted::class, 1);
        Event::assertDispatched(ResponseChunkReceived::class, 1); // buffered → one delta
        Event::assertDispatched(ResponseCompleted::class, 1);

        $assistant = $chat->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertSame('Hello', $assistant->content[0]['text']);
        $this->assertSame(7, $assistant->input_tokens);
        $this->assertDatabaseHas('cost_logs', ['usage_log_id' => $assistant->usage_log_id]);

        app(TenantContext::class)->forget();
    }

    public function test_stream_endpoint_queues_the_job(): void
    {
        Queue::fake();
        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('queue@amiw.test');
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['model_id' => $modelId])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/chats/{$chatId}/messages/stream", ['message' => 'hi'])
            ->assertStatus(202)->assertJsonPath('channel', "chat.{$chatId}");

        Queue::assertPushed(StreamChatResponseJob::class);
    }

    public function test_chat_can_be_created_without_model_then_switched(): void
    {
        ['token' => $token, 'modelId' => $modelId] = $this->setupTenant('switch@amiw.test');

        // No Groq key → no default model; the user picks one.
        $chatId = $this->withToken($token)->postJson('/api/v1/chats', ['title' => 'later'])
            ->assertCreated()->assertJsonPath('data.model_id', null)->json('data.id');

        // Pick (or switch) the model mid-chat.
        $this->withToken($token)->patchJson("/api/v1/chats/{$chatId}", ['model_id' => $modelId])
            ->assertOk()->assertJsonPath('data.model_id', $modelId);
    }

    public function test_new_chat_defaults_to_a_groq_model_when_key_present(): void
    {
        ['token' => $token, 'user' => $user] = $this->setupTenant('groqdefault@amiw.test');

        // Give the user an active Groq key + a Groq model.
        $groqId = (string) Provider::where('key', 'groq')->value('id');
        ProviderKey::create([
            'organization_id' => $user->current_organization_id,
            'provider_id' => $groqId,
            'owner_user_id' => $user->id,
            'label' => 'g', 'encrypted_key' => 'gsk_test', 'last_four' => 'test',
            'status' => ProviderKeyStatus::Active->value,
        ]);
        $groqModelId = AiModel::create([
            'provider_id' => $groqId, 'model_key' => 'llama-3.3-70b-versatile', 'name' => 'llama-3.3-70b-versatile',
        ])->id;

        // Created with no model_id → defaults to the Groq model.
        $this->withToken($token)->postJson('/api/v1/chats', ['title' => 'auto'])
            ->assertCreated()->assertJsonPath('data.model_id', $groqModelId);
    }

    public function test_streaming_action_surfaces_provider_errors(): void
    {
        Event::fake([ResponseStarted::class, ResponseCompleted::class]);
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'model not found']], 404)]);

        ['user' => $user, 'modelId' => $modelId, 'orgId' => $orgId] = $this->setupTenant('streamerr@amiw.test');
        app(TenantContext::class)->set($orgId);
        $chat = Chat::create(['created_by' => $user->id, 'model_id' => $modelId, 'title' => 'E']);

        // Should NOT throw — the error is recorded on the assistant message.
        app(StreamChatMessageAction::class)->execute($user, $chat, [['type' => 'text', 'text' => 'hi']]);

        $assistant = $chat->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertStringContainsString('⚠️', $assistant->content[0]['text']);
        $this->assertSame(0, $assistant->output_tokens); // marks it "done" for polling
        Event::assertDispatched(ResponseCompleted::class, 1);

        app(TenantContext::class)->forget();
    }
}
