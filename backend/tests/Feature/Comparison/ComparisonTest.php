<?php

declare(strict_types=1);

namespace Tests\Feature\Comparison;

use App\Models\User;
use App\Modules\Comparison\Jobs\GenerateComparisonResultJob;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ComparisonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Run fan-out jobs inline so the run finalizes within the request, and
        // route broadcasts to the null driver (no live Reverb in tests).
        config(['queue.default' => 'sync', 'broadcasting.default' => 'null']);
        $this->seed(ProviderCatalogSeeder::class);
    }

    /**
     * @return array{token: string, user: User, modelIds: array<int, string>}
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

        $models = collect(['gpt-4o', 'gpt-4o-mini'])->map(fn ($k) => AiModel::create([
            'provider_id' => $openaiId, 'model_key' => $k, 'name' => $k,
            'input_price' => 0.005, 'output_price' => 0.015,
        ])->id)->all();

        return ['token' => $token, 'user' => $user, 'modelIds' => $models];
    }

    private function okResponse(): array
    {
        return [
            'choices' => [['message' => ['content' => 'An answer.'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ];
    }

    public function test_store_creates_comparison_and_fans_out_jobs(): void
    {
        Queue::fake();
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('fan@amiw.test');

        $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'Explain recursion.', 'model_ids' => $modelIds,
        ])->assertCreated()
            ->assertJsonPath('data.latest_run.status', 'running')
            ->assertJsonCount(2, 'data.latest_run.results');

        $this->assertDatabaseCount('comparison_results', 2);
        Queue::assertPushed(GenerateComparisonResultJob::class, 2);
    }

    public function test_validation_rejects_fewer_than_two_models(): void
    {
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('few@amiw.test');

        $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'x', 'model_ids' => [$modelIds[0]],
        ])->assertUnprocessable()->assertJsonValidationErrorFor('model_ids');
    }

    public function test_validation_rejects_more_than_five_models(): void
    {
        ['token' => $token] = $this->setupTenant('many@amiw.test');
        $openaiId = (string) Provider::where('key', 'openai')->value('id');
        $ids = collect(range(1, 6))->map(fn ($i) => AiModel::create([
            'provider_id' => $openaiId, 'model_key' => "m{$i}", 'name' => "m{$i}",
        ])->id)->all();

        $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'x', 'model_ids' => $ids,
        ])->assertUnprocessable()->assertJsonValidationErrorFor('model_ids');
    }

    public function test_full_run_completes_when_all_models_succeed(): void
    {
        Http::fake(['*/chat/completions' => Http::response($this->okResponse())]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('ok@amiw.test');

        // QUEUE_CONNECTION=sync → fan-out jobs run inline during the request.
        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'Explain recursion.', 'model_ids' => $modelIds,
        ])->json('data.id');

        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $res->assertJsonPath('data.latest_run.status', 'completed');

        $results = $res->json('data.latest_run.results');
        $this->assertCount(2, $results);
        foreach ($results as $r) {
            $this->assertSame('completed', $r['status']);
            $this->assertSame('An answer.', $r['response']);
            $this->assertNotNull($r['cost']);
        }
        $this->assertDatabaseCount('usage_logs', 2);
    }

    public function test_run_is_partial_when_one_model_fails(): void
    {
        // First call succeeds, second returns auth error.
        Http::fake(['*/chat/completions' => Http::sequence()
            ->push($this->okResponse(), 200)
            ->push(['error' => ['message' => 'bad key']], 401)]);

        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('partial@amiw.test');

        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'Explain recursion.', 'model_ids' => $modelIds,
        ])->json('data.id');

        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $res->assertJsonPath('data.latest_run.status', 'partial');

        $statuses = collect($res->json('data.latest_run.results'))->pluck('status')->sort()->values()->all();
        $this->assertSame(['completed', 'error'], $statuses);
    }

    public function test_follow_up_turn_continues_each_models_thread(): void
    {
        Http::fake(['*/chat/completions' => Http::response($this->okResponse())]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('turns@amiw.test');

        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'First question.', 'model_ids' => $modelIds,
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/messages", ['message' => 'Second question.'])
            ->assertStatus(202);

        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $runs = $res->json('data.runs');
        $this->assertCount(2, $runs);
        $this->assertSame('First question.', $runs[0]['prompt']);
        $this->assertSame('Second question.', $runs[1]['prompt']);
        $this->assertSame('completed', $runs[1]['status']);

        // The 2nd turn must include each model's prior reply (own thread continued).
        Http::assertSent(function ($request) {
            $roles = array_column($request->data()['messages'] ?? [], 'role');

            return in_array('assistant', $roles, true) && count($roles) >= 3;
        });
    }

    public function test_comparison_forwards_reference_files_to_every_model(): void
    {
        Http::fake(['*/chat/completions' => Http::response($this->okResponse())]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('cmpfiles@amiw.test');

        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'Review the attached spec.',
            'model_ids' => $modelIds,
            'attachments' => [
                ['name' => 'spec.md', 'kind' => 'text', 'mime' => 'text/markdown', 'text' => 'SECRET_SPEC_BODY'],
                ['name' => 'diagram.png', 'kind' => 'image', 'mime' => 'image/png', 'url' => 'data:image/png;base64,AAAA'],
            ],
        ])->assertCreated()->json('data.id');

        // Both models' first message must carry the file text and the image part.
        Http::assertSent(function ($request) {
            $content = $request->data()['messages'][0]['content'] ?? null;
            $parts = is_array($content) ? $content : [];
            $hasText = collect($parts)->contains(fn ($p) => str_contains($p['text'] ?? '', 'SECRET_SPEC_BODY'));
            $hasImage = collect($parts)->contains(fn ($p) => ($p['type'] ?? '') === 'image_url');

            return $hasText && $hasImage;
        });

        // The run resource exposes lightweight metadata only (no file bodies).
        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $atts = $res->json('data.runs.0.attachments');
        $this->assertSame(['spec.md', 'diagram.png'], collect($atts)->pluck('name')->all());
        $this->assertArrayNotHasKey('text', $atts[0]);
    }

    public function test_follow_up_turn_accepts_files_only(): void
    {
        Http::fake(['*/chat/completions' => Http::response($this->okResponse())]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('cmpfilesonly@amiw.test');

        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'First.', 'model_ids' => $modelIds,
        ])->json('data.id');

        // No message text — just a file. Must be accepted.
        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/messages", [
            'attachments' => [['name' => 'data.csv', 'kind' => 'text', 'mime' => 'text/csv', 'text' => 'a,b\n1,2']],
        ])->assertStatus(202);

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/messages", [])
            ->assertStatus(422)->assertJsonValidationErrorFor('message');
    }

    public function test_run_fails_when_user_has_no_key(): void
    {
        ['token' => $token, 'modelIds' => $modelIds, 'user' => $user] = $this->setupTenant('nokey@amiw.test');
        $user->providerKeys()->withoutGlobalScopes()->delete();

        $id = $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'x', 'model_ids' => $modelIds,
        ])->json('data.id');

        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $res->assertJsonPath('data.latest_run.status', 'failed');
        $this->assertSame('auth', $res->json('data.latest_run.results.0.error.code'));
    }
}
