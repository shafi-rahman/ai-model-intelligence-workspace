<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_endpoint_is_rate_limited(): void
    {
        // throttle:auth = 5/min by email+ip → the 6th attempt is blocked.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'nobody@amiw.test', 'password' => 'wrong'])
                ->assertStatus(422); // validation/credential failure, not throttled yet
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@amiw.test', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_readiness_probe_reports_dependencies(): void
    {
        $res = $this->getJson('/readyz');

        $this->assertContains($res->status(), [200, 503]);
        $res->assertJsonStructure(['status', 'checks' => ['database', 'redis']]);
    }
}
