<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ada Lovelace',
            'email' => 'ada@amiw.test',
            'password' => 'Sup3r-Secret!',
            'password_confirmation' => 'Sup3r-Secret!',
        ], $overrides);
    }

    public function test_register_creates_user_organization_and_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registerPayload());

        $response->assertCreated()
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'current_organization' => ['id', 'plan']]]);

        $user = User::where('email', 'ada@amiw.test')->firstOrFail();
        $this->assertNotNull($user->current_organization_id);

        // Owner membership created, and the org context points at the new org.
        $this->assertSame('owner', $user->organizations()->first()->pivot->role);
        $this->assertSame($user->current_organization_id, $response->json('user.current_organization.id'));
        $this->assertSame('free', $response->json('user.current_organization.plan'));
    }

    public function test_register_requires_unique_email(): void
    {
        User::factory()->create(['email' => 'ada@amiw.test']);

        $this->postJson('/api/v1/auth/register', $this->registerPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('email');
    }

    public function test_register_requires_password_confirmation(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload([
            'password_confirmation' => 'mismatch',
        ]))->assertUnprocessable()->assertJsonValidationErrorFor('password');
    }

    public function test_login_succeeds_with_valid_credentials(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload());

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ada@amiw.test',
            'password' => 'Sup3r-Secret!',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id']]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registerPayload());

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ada@amiw.test',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrorFor('email');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_and_logout_use_real_token(): void
    {
        $token = $this->postJson('/api/v1/auth/register', $this->registerPayload())->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('user.email', 'ada@amiw.test');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // Token row is revoked (deleted). A fresh request would 401; in-process the
        // RequestGuard caches the resolved user, so we assert revocation via the DB.
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Flush the cached guard user, then confirm a new request is unauthorized.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_tenant_middleware_sets_context_for_member(): void
    {
        Route::middleware(['auth:sanctum', 'tenant'])
            ->get('/api/v1/_tenant-check', fn () => ['org' => app(TenantContext::class)->id()]);

        $token = $this->postJson('/api/v1/auth/register', $this->registerPayload())->json('token');
        $expected = User::where('email', 'ada@amiw.test')->value('current_organization_id');

        $this->withToken($token)->getJson('/api/v1/_tenant-check')
            ->assertOk()->assertJsonPath('org', $expected);
    }

    public function test_tenant_middleware_blocks_user_without_active_org(): void
    {
        Route::middleware(['auth:sanctum', 'tenant'])
            ->get('/api/v1/_tenant-check', fn () => ['ok' => true]);

        $user = User::factory()->create(['current_organization_id' => null]);
        $token = $user->createToken('auth')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/_tenant-check')->assertStatus(409);
    }

    public function test_tenant_middleware_blocks_non_member(): void
    {
        Route::middleware(['auth:sanctum', 'tenant'])
            ->get('/api/v1/_tenant-check', fn () => ['ok' => true]);

        // User points at an org they are not a member of.
        $foreignOrgOwner = User::factory()->create();
        $foreignOrg = Organization::create([
            'name' => 'Foreign', 'slug' => 'foreign-org', 'owner_id' => $foreignOrgOwner->id,
        ]);
        $user = User::factory()->create(['current_organization_id' => $foreignOrg->id]);
        $token = $user->createToken('auth')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/_tenant-check')->assertStatus(403);
    }
}
