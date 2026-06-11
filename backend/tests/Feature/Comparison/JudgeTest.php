<?php

declare(strict_types=1);

namespace Tests\Feature\Comparison;

use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JudgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'broadcasting.default' => 'null']);
        $this->seed(ProviderCatalogSeeder::class);
    }

    /**
     * @return array{token: string, modelIds: array<int, string>}
     */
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

        $modelIds = collect(['gpt-4o', 'gpt-4o-mini'])->map(fn ($k) => AiModel::create([
            'provider_id' => $openaiId, 'model_key' => $k, 'name' => $k,
            'input_price' => 0.005, 'output_price' => 0.015,
        ])->id)->all();

        return ['token' => $token, 'modelIds' => $modelIds];
    }

    /**
     * Route the shared /chat/completions endpoint to the right canned body based on
     * the prompt: generation answer, judge scores, or consensus.
     *
     * @param  array<string, mixed>  $scores
     */
    private function fakeProvider(array $scores): void
    {
        Http::fake(['*/chat/completions' => function (ClientRequest $request) use ($scores) {
            $body = json_encode($request->data());

            if (str_contains($body, 'impartial evaluator')) {
                return Http::response($this->chatBody(json_encode($scores)));
            }
            if (str_contains($body, 'synthesize')) {
                return Http::response($this->chatBody(json_encode([
                    'combined_answer' => 'Combined.',
                    'shared_insights' => ['both agree on X'],
                    'missing_information' => ['neither covered Y'],
                ])));
            }

            return Http::response($this->chatBody('An answer.'));
        }]);
    }

    private function chatBody(string $content): array
    {
        return [
            'choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ];
    }

    /** @param array<int, string> $modelIds */
    private function createCompletedComparison(string $token, array $modelIds): string
    {
        return $this->withToken($token)->postJson('/api/v1/comparisons', [
            'prompt' => 'Explain recursion.', 'model_ids' => $modelIds,
        ])->json('data.id');
    }

    private function clearWinScores(): array
    {
        return ['scores' => [
            ['response' => 'A', 'accuracy' => 90, 'completeness' => 90, 'structure' => 90, 'creativity' => 90, 'reasoning' => 90, 'rationale' => 'strong'],
            ['response' => 'B', 'accuracy' => 40, 'completeness' => 40, 'structure' => 40, 'creativity' => 40, 'reasoning' => 40, 'rationale' => 'weak'],
        ]];
    }

    public function test_judging_scores_results_picks_winner_and_writes_consensus(): void
    {
        $this->fakeProvider($this->clearWinScores());
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('judge@amiw.test');
        $id = $this->createCompletedComparison($token, $modelIds);

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/judge")
            ->assertStatus(202)->assertJsonPath('channel', "comparison.{$id}");

        // Both results scored.
        $this->assertDatabaseCount('judge_results', 2);

        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();

        // A clear winner is recorded (margin 50 > tie margin).
        $this->assertNotNull($res->json('data.latest_run.winner_result_id'));

        $overalls = collect($res->json('data.latest_run.results'))
            ->map(fn ($r) => $r['judge']['overall'])->sort()->values()->all();
        $this->assertSame([40, 90], $overalls);

        // Consensus written and reuses the judge model.
        $this->assertSame('Combined.', $res->json('data.latest_run.consensus.combined_answer'));
        $this->assertNotEmpty($res->json('data.latest_run.consensus.shared_insights'));
    }

    public function test_self_judged_flag_set_when_judge_shares_provider(): void
    {
        $this->fakeProvider($this->clearWinScores());
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('self@amiw.test');
        $id = $this->createCompletedComparison($token, $modelIds);

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/judge")->assertStatus(202);

        // Judge is an OpenAI model; both candidates are OpenAI → flagged.
        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        foreach ($res->json('data.latest_run.results') as $r) {
            $this->assertTrue($r['judge']['self_judged']);
        }
    }

    public function test_tie_leaves_winner_null(): void
    {
        $this->fakeProvider(['scores' => [
            ['response' => 'A', 'accuracy' => 90, 'completeness' => 90, 'structure' => 90, 'creativity' => 90, 'reasoning' => 90, 'rationale' => 'a'],
            ['response' => 'B', 'accuracy' => 89, 'completeness' => 89, 'structure' => 89, 'creativity' => 89, 'reasoning' => 89, 'rationale' => 'b'],
        ]]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('tie@amiw.test');
        $id = $this->createCompletedComparison($token, $modelIds);

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/judge")->assertStatus(202);

        // 90 vs 89 → within the 3-point tie margin → no hard winner.
        $res = $this->withToken($token)->getJson("/api/v1/comparisons/{$id}")->assertOk();
        $this->assertNull($res->json('data.latest_run.winner_result_id'));
    }

    public function test_judge_requires_two_completed_results(): void
    {
        // Generation fails (401) → no completed results.
        Http::fake(['*/chat/completions' => Http::response(['error' => ['message' => 'bad']], 401)]);
        ['token' => $token, 'modelIds' => $modelIds] = $this->setupTenant('few@amiw.test');
        $id = $this->createCompletedComparison($token, $modelIds);

        $this->withToken($token)->postJson("/api/v1/comparisons/{$id}/judge")
            ->assertStatus(422)->assertJsonValidationErrorFor('run');
    }
}
