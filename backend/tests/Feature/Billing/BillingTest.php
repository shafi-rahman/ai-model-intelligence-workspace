<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Support\BillingService;
use App\Modules\Organization\Enums\Role;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProviderCatalogSeeder::class);
    }

    /** @return array{string, User} */
    private function owner(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'Owner', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        return [$token, User::where('email', $email)->firstOrFail()];
    }

    public function test_status_for_unconfigured_billing(): void
    {
        [$token] = $this->owner('bill@amiw.test');

        $this->withToken($token)->getJson('/api/v1/billing')
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('plan', 'free')
            ->assertJsonPath('subscription', null)
            ->assertJsonPath('available_plans.0.plan', 'pro');
    }

    public function test_billing_requires_manage_billing_permission(): void
    {
        [, $owner] = $this->owner('bill2@amiw.test');
        $member = User::factory()->create(['current_organization_id' => $owner->current_organization_id]);
        $owner->currentOrganization->users()->attach($member->id, ['role' => Role::Admin->value, 'joined_at' => now()]);
        $token = $member->createToken('auth')->plainTextToken; // admin lacks manage_billing

        $this->withToken($token)->getJson('/api/v1/billing')->assertStatus(403);
    }

    public function test_checkout_returns_503_when_not_configured(): void
    {
        [$token] = $this->owner('bill3@amiw.test');

        $this->withToken($token)->postJson('/api/v1/billing/checkout', ['plan' => 'pro'])
            ->assertStatus(503);
    }

    public function test_webhook_subscription_event_upgrades_plan(): void
    {
        config(['billing.prices.pro' => 'price_pro_123']);
        [, $owner] = $this->owner('bill4@amiw.test');
        $org = $owner->currentOrganization;
        $org->update(['stripe_customer_id' => 'cus_abc']);

        app(BillingService::class)->applyEvent([
            'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_1', 'customer' => 'cus_abc', 'status' => 'active',
                'items' => ['data' => [['price' => ['id' => 'price_pro_123']]]],
            ]],
        ]);

        $this->assertSame('pro', $org->fresh()->plan->value);
        $this->assertDatabaseHas('subscriptions', ['organization_id' => $org->id, 'plan' => 'pro', 'status' => 'active']);
    }

    public function test_webhook_deleted_event_downgrades_to_free(): void
    {
        [, $owner] = $this->owner('bill5@amiw.test');
        $org = $owner->currentOrganization;
        $org->update(['stripe_customer_id' => 'cus_del', 'plan' => 'team']);
        $org->subscription()->create(['plan' => 'team', 'status' => 'active', 'stripe_subscription_id' => 'sub_2']);

        app(BillingService::class)->applyEvent([
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_2', 'customer' => 'cus_del', 'status' => 'canceled']],
        ]);

        $this->assertSame('free', $org->fresh()->plan->value);
        $this->assertDatabaseHas('subscriptions', ['organization_id' => $org->id, 'status' => 'canceled']);
    }

    public function test_webhook_endpoint_rejects_invalid_signature(): void
    {
        $this->postJson('/api/v1/billing/webhook', ['type' => 'customer.subscription.updated'])
            ->assertStatus(400);
    }
}
