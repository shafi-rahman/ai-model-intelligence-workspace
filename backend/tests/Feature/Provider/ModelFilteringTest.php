<?php

declare(strict_types=1);

namespace Tests\Feature\Provider;

use App\Models\User;
use App\Modules\Comparison\Support\JudgeModelResolver;
use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use App\Modules\Provider\Models\ProviderKey;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ModelFilteringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    public function test_sync_skips_non_chat_models(): void
    {
        Http::fake(['*/models' => Http::response(['data' => [
            ['id' => 'gpt-4o'],
            ['id' => 'text-embedding-3-small'],
            ['id' => 'some-reranker-v2'],
            ['id' => 'gpt-4o-mini'],
        ]])]);

        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => 'filter@amiw.test',
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');
        $openaiId = (string) Provider::where('key', 'openai')->value('id');
        $keyId = $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $openaiId, 'label' => 'k', 'key' => 'sk-validkey1',
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/provider-keys/{$keyId}/sync-models")
            ->assertOk()->assertJsonCount(2, 'data'); // only the two chat models

        $this->assertDatabaseHas('models', ['model_key' => 'gpt-4o']);
        $this->assertDatabaseMissing('models', ['model_key' => 'text-embedding-3-small']);
        $this->assertDatabaseMissing('models', ['model_key' => 'some-reranker-v2']);

        // Pricing applied from the maintained reference at sync time.
        $gpt4o = AiModel::where('model_key', 'gpt-4o')->firstOrFail();
        $this->assertSame('0.002500', $gpt4o->input_price);
        $this->assertSame('0.010000', $gpt4o->output_price);
    }

    public function test_default_judge_skips_non_chat_models(): void
    {
        $user = User::factory()->create();
        $org = $user->ownedOrganizations()->create(['name' => 'O', 'slug' => 'o-'.$user->id]);
        $user->update(['current_organization_id' => $org->id]);

        $openai = Provider::where('key', 'openai')->firstOrFail();
        app(TenantContext::class)->set($org->id);
        ProviderKey::create([
            'provider_id' => $openai->id, 'owner_user_id' => $user->id,
            'label' => 'k', 'encrypted_key' => 'sk-x', 'last_four' => 'xxxx',
            'status' => ProviderKeyStatus::Active,
        ]);

        // An embedding model would sort first alphabetically — must be skipped.
        AiModel::create(['provider_id' => $openai->id, 'model_key' => 'aaa-embedding-model', 'name' => 'emb']);
        AiModel::create(['provider_id' => $openai->id, 'model_key' => 'gpt-4o', 'name' => 'gpt-4o']);

        $judge = app(JudgeModelResolver::class)->resolve($user, null);

        $this->assertSame('gpt-4o', $judge->model->model_key);
        app(TenantContext::class)->forget();
    }
}
