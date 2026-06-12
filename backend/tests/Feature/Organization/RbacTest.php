<?php

declare(strict_types=1);

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use App\Modules\Organization\Models\Organization;
use Database\Seeders\ProviderCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacTest extends TestCase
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

    /** A user whose active org is $org, with the given role. */
    private function memberIn(Organization $org, Role $role): string
    {
        $u = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($u->id, ['role' => $role->value, 'joined_at' => now()]);

        return $u->createToken('auth')->plainTextToken;
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_owner_me_exposes_role_and_all_permissions(): void
    {
        [$token] = $this->owner('owner@amiw.test');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('user.permissions', fn ($p) => in_array('manage_team', $p) && in_array('manage_billing', $p) && count($p) === 6);
    }

    public function test_member_has_limited_permissions(): void
    {
        [, $owner] = $this->owner('o2@amiw.test');
        $token = $this->memberIn($owner->currentOrganization, Role::Member);

        $this->as($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'member')
            ->assertJsonPath('user.permissions', ['create_projects', 'view_costs']);
    }

    public function test_owner_can_add_member_and_roster_lists_them(): void
    {
        [$token, $owner] = $this->owner('o3@amiw.test');
        User::factory()->create(['email' => 'bob@amiw.test']);

        $this->withToken($token)->postJson('/api/v1/organization/members', ['email' => 'bob@amiw.test', 'role' => 'member'])
            ->assertCreated();

        $this->withToken($token)->getJson('/api/v1/organization/members')->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.added', 'user_id' => $owner->id]);
    }

    public function test_member_cannot_manage_team(): void
    {
        [, $owner] = $this->owner('o4@amiw.test');
        User::factory()->create(['email' => 'carol@amiw.test']);
        $memberToken = $this->memberIn($owner->currentOrganization, Role::Member);

        $this->as($memberToken)->postJson('/api/v1/organization/members', ['email' => 'carol@amiw.test', 'role' => 'member'])
            ->assertStatus(403);
    }

    public function test_csv_export_requires_export_permission(): void
    {
        [$ownerToken, $owner] = $this->owner('o5@amiw.test');
        $viewerToken = $this->memberIn($owner->currentOrganization, Role::Viewer);

        $this->as($viewerToken)->get('/api/v1/reports/usage.csv')->assertStatus(403);
        $this->as($ownerToken)->get('/api/v1/reports/usage.csv')->assertOk();
    }

    public function test_cannot_assign_owner_role(): void
    {
        [$token] = $this->owner('o6@amiw.test');
        User::factory()->create(['email' => 'dave@amiw.test']);

        $this->withToken($token)->postJson('/api/v1/organization/members', ['email' => 'dave@amiw.test', 'role' => 'owner'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('role');
    }

    public function test_plan_member_limit_enforced(): void
    {
        [$token, $owner] = $this->owner('o7@amiw.test'); // free plan → max 3 members
        foreach (['m1', 'm2', 'm3'] as $i => $name) {
            User::factory()->create(['email' => "{$name}@amiw.test"]);
            $res = $this->withToken($token)->postJson('/api/v1/organization/members', ['email' => "{$name}@amiw.test", 'role' => 'member']);
            // owner + m1 + m2 = 3 allowed; m3 exceeds.
            if ($i < 2) {
                $res->assertCreated();
            } else {
                $res->assertStatus(403);
            }
        }
    }

    public function test_owner_cannot_be_removed_and_roles_can_change(): void
    {
        [$token, $owner] = $this->owner('o8@amiw.test');
        $bob = User::factory()->create(['email' => 'bob8@amiw.test']);
        $this->withToken($token)->postJson('/api/v1/organization/members', ['email' => 'bob8@amiw.test', 'role' => 'member'])->assertCreated();

        // Promote bob, then remove him.
        $this->withToken($token)->patchJson("/api/v1/organization/members/{$bob->id}", ['role' => 'manager'])->assertOk();
        $this->withToken($token)->deleteJson("/api/v1/organization/members/{$bob->id}")->assertOk();

        // Owner is protected.
        $this->withToken($token)->deleteJson("/api/v1/organization/members/{$owner->id}")->assertUnprocessable();
    }
}
