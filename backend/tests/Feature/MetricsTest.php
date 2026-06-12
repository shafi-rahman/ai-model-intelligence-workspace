<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetricsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    public function test_metrics_endpoint_exposes_prometheus_text(): void
    {
        $res = $this->get('/metrics');
        $res->assertOk();
        $this->assertStringContainsString('text/plain', $res->headers->get('content-type'));

        $body = $res->getContent();
        $this->assertStringContainsString('# TYPE amiw_users_total gauge', $body);
        $this->assertStringContainsString('amiw_users_total', $body);
        $this->assertStringContainsString('amiw_failed_jobs_total', $body);
    }

    public function test_metrics_endpoint_token_guard(): void
    {
        config(['metrics.token' => 'secret-metrics']);

        $this->get('/metrics')->assertStatus(401);
        $this->get('/metrics?token=wrong')->assertStatus(401);
        $this->get('/metrics?token=secret-metrics')->assertOk();
    }
}
