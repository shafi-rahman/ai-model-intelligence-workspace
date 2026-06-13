<?php

declare(strict_types=1);

namespace Tests\Feature\Provider;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    /** @return array{string, array<int,string>} */
    private function tenantWithModels(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        $openai = Provider::where('key', 'openai')->firstOrFail();
        $ids = collect(['gpt-4o', 'gpt-4o-mini', 'o1-preview'])
            ->map(fn ($k) => AiModel::create(['provider_id' => $openai->id, 'model_key' => $k, 'name' => $k])->id)
            ->all();

        return [$token, $ids];
    }

    public function test_index_returns_all_when_nothing_selected(): void
    {
        [$token] = $this->tenantWithModels('sel@amiw.test');
        $this->withToken($token)->getJson('/api/v1/models')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_selection_filters_the_picker(): void
    {
        [$token, $ids] = $this->tenantWithModels('sel2@amiw.test');

        $this->withToken($token)->putJson('/api/v1/model-selection', ['model_ids' => [$ids[0], $ids[1]]])
            ->assertOk()->assertJsonPath('count', 2);

        // Default picker → only selected (2); ?all=1 → full catalog (3).
        $this->withToken($token)->getJson('/api/v1/models')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($token)->getJson('/api/v1/models?all=1')->assertOk()->assertJsonCount(3, 'data');
        $this->withToken($token)->getJson('/api/v1/model-selection')->assertOk()->assertJsonCount(2, 'model_ids');
    }

    public function test_updating_selection_requires_manage_providers(): void
    {
        [, $owner] = (function () {
            $token = $this->postJson('/api/v1/auth/register', [
                'name' => 'O', 'email' => 'selowner@amiw.test',
                'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
            ])->json('token');

            return [$token, User::where('email', 'selowner@amiw.test')->firstOrFail()];
        })();

        // A viewer lacks manage_providers.
        $viewer = User::factory()->create(['current_organization_id' => $owner->current_organization_id]);
        $owner->currentOrganization->users()->attach($viewer->id, ['role' => Role::Viewer->value, 'joined_at' => now()]);
        $token = $viewer->createToken('auth')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/model-selection', ['model_ids' => []])->assertStatus(403);
    }
}
