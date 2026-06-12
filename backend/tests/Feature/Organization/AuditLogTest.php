<?php

declare(strict_types=1);

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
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

    public function test_owner_sees_audit_trail_with_filter(): void
    {
        [$token] = $this->owner('audit@amiw.test');
        User::factory()->create(['email' => 'newbie@amiw.test']);

        // Generates a member.added audit entry.
        $this->withToken($token)->postJson('/api/v1/organization/members', ['email' => 'newbie@amiw.test', 'role' => 'member'])
            ->assertCreated();

        $this->withToken($token)->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'member.added')
            ->assertJsonPath('data.0.actor.email', 'audit@amiw.test');

        $this->withToken($token)->getJson('/api/v1/audit-logs?action=member.added')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/audit-logs?action=nonexistent')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_audit_trail_requires_manage_team(): void
    {
        [, $owner] = $this->owner('audit2@amiw.test');
        $member = User::factory()->create(['current_organization_id' => $owner->current_organization_id]);
        $owner->currentOrganization->users()->attach($member->id, ['role' => Role::Member->value, 'joined_at' => now()]);
        $token = $member->createToken('auth')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/audit-logs')->assertStatus(403);
    }

    public function test_audit_trail_is_org_scoped(): void
    {
        [$tokenA] = $this->owner('a-audit@amiw.test');
        User::factory()->create(['email' => 'x@amiw.test']);
        $this->withToken($tokenA)->postJson('/api/v1/organization/members', ['email' => 'x@amiw.test', 'role' => 'member']);

        // A different org sees none of A's audit entries.
        [$tokenB] = $this->owner('b-audit@amiw.test');
        $this->app['auth']->forgetGuards(); // avoid the in-process guard caching user A
        $this->withToken($tokenB)->getJson('/api/v1/audit-logs')->assertOk()->assertJsonCount(0, 'data');
    }
}
