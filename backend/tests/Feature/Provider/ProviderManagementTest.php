<?php

declare(strict_types=1);

namespace Tests\Feature\Provider;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use App\Modules\Provider\Models\Provider;
use App\Modules\Provider\Models\ProviderKey;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProviderManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    /** Register via the real endpoint and return [token, user]. */
    private function newTenant(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'User', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        return [$token, User::where('email', $email)->firstOrFail()];
    }

    private function openAiId(): string
    {
        return (string) Provider::where('key', 'openai')->value('id');
    }

    /**
     * Authenticate as a token, flushing any guard-cached user first. Needed when a
     * single test alternates between identities (the RequestGuard caches per process).
     */
    private function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_seeder_populates_nine_providers_with_capabilities(): void
    {
        $this->assertSame(9, Provider::count());

        $openai = Provider::where('key', 'openai')->firstOrFail();
        $this->assertTrue($openai->capabilities['embeddings']);
        $this->assertTrue($openai->capabilities['vision']);

        $deepseek = Provider::where('key', 'deepseek')->firstOrFail();
        $this->assertFalse($deepseek->capabilities['vision']);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(ProviderCatalogSeeder::class);
        $this->assertSame(9, Provider::count());
    }

    public function test_catalog_endpoint_lists_providers(): void
    {
        [$token] = $this->newTenant('cat@amiw.test');

        $this->withToken($token)->getJson('/api/v1/providers')
            ->assertOk()
            ->assertJsonCount(9, 'data')
            ->assertJsonPath('data.0.capabilities.chat', true);
    }

    public function test_store_creates_encrypted_key_without_leaking_secret(): void
    {
        [$token, $user] = $this->newTenant('store@amiw.test');

        $response = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $this->openAiId(),
            'label' => 'My OpenAI key',
            'key' => 'sk-supersecret-7890',
        ])->assertCreated();

        // Response exposes only last_four, never the secret.
        $response->assertJsonPath('data.last_four', '7890')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonMissing(['key' => 'sk-supersecret-7890']);

        $key = ProviderKey::withoutGlobalScopes()->where('owner_user_id', $user->id)->firstOrFail();
        $this->assertSame('sk-supersecret-7890', $key->encrypted_key); // decrypts
        $this->assertNotSame('sk-supersecret-7890', $key->getRawOriginal('encrypted_key')); // ciphertext at rest

        $this->assertDatabaseHas('audit_logs', ['action' => 'provider_key.created', 'user_id' => $user->id]);
    }

    public function test_store_validates_provider_exists(): void
    {
        [$token] = $this->newTenant('val@amiw.test');

        $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => '00000000-0000-7000-8000-000000000000',
            'label' => 'x', 'key' => 'sk-1234567890',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('provider_id');
    }

    public function test_test_endpoint_reports_unavailable_for_provider_without_driver(): void
    {
        [$token] = $this->newTenant('test@amiw.test');
        $anthropicId = (string) Provider::where('key', 'anthropic')->value('id');
        $id = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $anthropicId, 'label' => 'k', 'key' => 'sk-abcdefgh',
        ])->json('data.id');

        // No driver for Anthropic yet → verification is unavailable (null).
        $this->withToken($token)->postJson("/api/v1/provider-keys/{$id}/test")
            ->assertOk()->assertJsonPath('verified', null);
    }

    public function test_test_endpoint_verifies_openai_key_via_driver(): void
    {
        Http::fake(['*/models' => Http::response(['data' => [['id' => 'gpt-4o']]])]);
        [$token] = $this->newTenant('verify@amiw.test');
        $id = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $this->openAiId(), 'label' => 'k', 'key' => 'sk-validkey1',
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/provider-keys/{$id}/test")
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('key.status', 'active')
            ->assertJsonPath('key.last_validated_at', fn ($v) => $v !== null);
    }

    public function test_test_endpoint_marks_key_invalid_on_auth_failure(): void
    {
        Http::fake(['*/models' => Http::response(['error' => ['message' => 'bad key']], 401)]);
        [$token] = $this->newTenant('bad@amiw.test');
        $id = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $this->openAiId(), 'label' => 'k', 'key' => 'sk-badkey123',
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/provider-keys/{$id}/test")
            ->assertOk()
            ->assertJsonPath('verified', false)
            ->assertJsonPath('key.status', 'invalid');
    }

    public function test_keys_are_isolated_per_user_within_the_same_org(): void
    {
        [$tokenA, $userA] = $this->newTenant('owner@amiw.test');
        $orgId = $userA->current_organization_id;

        // Second user joins the SAME org as a member.
        $userB = User::factory()->create(['current_organization_id' => $orgId]);
        $userA->currentOrganization->users()->attach($userB->id, [
            'role' => Role::Member->value, 'joined_at' => now(),
        ]);
        $tokenB = $userB->createToken('auth')->plainTextToken;

        $keyAId = $this->asToken($tokenA)->postJson('/api/v1/provider-keys', [
            'provider_id' => $this->openAiId(), 'label' => 'A', 'key' => 'sk-aaaa1111',
        ])->json('data.id');

        $this->asToken($tokenB)->postJson('/api/v1/provider-keys', [
            'provider_id' => $this->openAiId(), 'label' => 'B', 'key' => 'sk-bbbb2222',
        ])->assertCreated();

        // Each user sees only their own key, despite sharing the org.
        $this->asToken($tokenA)->getJson('/api/v1/provider-keys')->assertJsonCount(1, 'data');
        $this->asToken($tokenB)->getJson('/api/v1/provider-keys')->assertJsonCount(1, 'data');

        // B cannot delete A's key.
        $this->asToken($tokenB)->deleteJson("/api/v1/provider-keys/{$keyAId}")->assertNotFound();
        // A can.
        $this->asToken($tokenA)->deleteJson("/api/v1/provider-keys/{$keyAId}")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'provider_key.deleted']);
    }
}
