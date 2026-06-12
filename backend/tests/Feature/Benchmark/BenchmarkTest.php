<?php

declare(strict_types=1);

namespace Tests\Feature\Benchmark;

use App\Models\User;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BenchmarkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'broadcasting.default' => 'null']);
        $this->seed(ProviderCatalogSeeder::class);
    }

    /** @return array{token: string, modelIds: array<int,string>} */
    private function setupTenant(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        $openaiId = (string) Provider::where('key', 'openai')->value('id');
        $this->withToken($token)->postJson('/api/v1/provider-keys', [
            'provider_id' => $openaiId, 'label' => 'k', 'key' => 'sk-validkey1',
        ])->assertCreated();

        $ids = collect(['gpt-4o', 'gpt-4o-mini'])->map(fn ($k) => AiModel::create([
            'provider_id' => $openaiId, 'model_key' => $k, 'name' => $k,
            'input_price' => 0.005, 'output_price' => 0.015,
        ])->id)->all();

        return ['token' => $token, 'modelIds' => $ids];
    }

    public function test_create_and_run_aggregates_per_model(): void
    {
        Http::fake(['*/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'ans'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ])]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('bench@amiw.test');

        $id = $this->withToken($token)->postJson('/api/v1/benchmarks', [
            'name' => 'Speed test', 'prompts' => ['Q1', 'Q2'], 'model_ids' => $modelIds,
        ])->assertCreated()->json('data.id');

        // sync queue → run executes inline during the request.
        $this->withToken($token)->postJson("/api/v1/benchmarks/{$id}/run")->assertStatus(202);

        $res = $this->withToken($token)->getJson("/api/v1/benchmarks/{$id}")->assertOk();
        $res->assertJsonPath('data.runs.0.status', 'completed');

        $results = collect($res->json('data.runs.0.results'));
        $this->assertCount(2, $results); // one row per model
        $first = $results->firstWhere('model_name', 'gpt-4o');
        $this->assertSame(2, $first['requests']);  // 2 prompts
        $this->assertSame(2, $first['successes']);
        // cost per call = (100/1000)*0.005 + (50/1000)*0.015 = 0.00125; x2 prompts = 0.0025
        $this->assertEqualsWithDelta(0.0025, $first['total_cost'], 0.0000001);
        $this->assertSame(300, $first['total_tokens']); // 150 x 2
    }

    public function test_validation_requires_prompts_and_models(): void
    {
        ['token' => $token] = $this->setupTenant('benchval@amiw.test');

        $this->withToken($token)->postJson('/api/v1/benchmarks', ['name' => 'x', 'prompts' => [], 'model_ids' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['prompts', 'model_ids']);
    }

    public function test_run_records_errors_when_no_key(): void
    {
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('benchnokey@amiw.test');
        User::where('email', 'benchnokey@amiw.test')->first()->providerKeys()->withoutGlobalScopes()->delete();

        $id = $this->withToken($token)->postJson('/api/v1/benchmarks', [
            'name' => 'b', 'prompts' => ['Q1'], 'model_ids' => [$modelIds[0]],
        ])->json('data.id');
        $this->withToken($token)->postJson("/api/v1/benchmarks/{$id}/run")->assertStatus(202);

        $results = collect($this->withToken($token)->getJson("/api/v1/benchmarks/{$id}")->json('data.runs.0.results'));
        $this->assertSame(1, $results->first()['errors']);
        $this->assertSame(0, $results->first()['successes']);
    }
}
