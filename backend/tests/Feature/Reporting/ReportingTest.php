<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Models\User;
use App\Modules\Organization\Support\TenantContext;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use App\Modules\Reporting\Models\CostLog;
use App\Modules\Reporting\Models\UsageLog;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    /** Register a tenant and seed usage_logs + cost_logs for it. */
    private function tenantWithUsage(string $email): string
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');
        $user = User::where('email', $email)->firstOrFail();

        $provider = Provider::where('key', 'openai')->firstOrFail();
        $model = AiModel::create(['provider_id' => $provider->id, 'model_key' => 'gpt-4o', 'name' => 'gpt-4o']);

        app(TenantContext::class)->set($user->current_organization_id);
        foreach ([[100, 50, 0.5], [200, 100, 1.0]] as [$in, $out, $cost]) {
            $log = UsageLog::create([
                'user_id' => $user->id, 'provider_id' => $provider->id, 'model_id' => $model->id,
                'input_tokens' => $in, 'output_tokens' => $out, 'status' => 'success',
            ]);
            CostLog::create(['usage_log_id' => $log->id, 'unit_prices' => ['input' => null, 'output' => null], 'cost' => $cost]);
        }
        app(TenantContext::class)->forget();

        return $token;
    }

    public function test_summary_aggregates_totals_provider_and_models(): void
    {
        $token = $this->tenantWithUsage('rep@amiw.test');

        $res = $this->withToken($token)->getJson('/api/v1/reports/summary')->assertOk();

        $res->assertJsonPath('data.totals.requests', 2)
            ->assertJsonPath('data.totals.tokens', 450) // 150 + 300
            ->assertJsonPath('data.totals.cost', 1.5)
            ->assertJsonPath('data.by_provider.0.provider', 'OpenAI')
            ->assertJsonPath('data.by_provider.0.requests', 2)
            ->assertJsonPath('data.top_models.0.model', 'gpt-4o');
    }

    public function test_usage_grouped_by_provider(): void
    {
        $token = $this->tenantWithUsage('rep2@amiw.test');

        $this->withToken($token)->getJson('/api/v1/reports/usage?group_by=provider')->assertOk()
            ->assertJsonPath('group_by', 'provider')
            ->assertJsonPath('data.0.label', 'OpenAI')
            ->assertJsonPath('data.0.cost', 1.5);
    }

    public function test_csv_export(): void
    {
        $token = $this->tenantWithUsage('rep3@amiw.test');

        $res = $this->withToken($token)->get('/api/v1/reports/usage.csv');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('content-type'));
        $body = $res->streamedContent();
        $this->assertStringContainsString('provider,requests,tokens,cost', $body);
        $this->assertStringContainsString('OpenAI', $body);
    }

    public function test_reporting_is_org_scoped(): void
    {
        $this->tenantWithUsage('rep4@amiw.test');
        // A different tenant with no usage sees zeros.
        $otherToken = $this->postJson('/api/v1/auth/register', [
            'name' => 'O', 'email' => 'other@amiw.test',
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        $this->withToken($otherToken)->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonPath('data.totals.requests', 0)
            ->assertJsonPath('data.totals.cost', 0);
    }
}
