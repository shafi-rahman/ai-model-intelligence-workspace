<?php

declare(strict_types=1);

namespace Tests\Feature\PromptLibrary;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromptLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $email): array
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'U', 'email' => $email,
            'password' => 'Sup3r-Secret!', 'password_confirmation' => 'Sup3r-Secret!',
        ])->json('token');

        return [$token, User::where('email', $email)->firstOrFail()];
    }

    public function test_create_makes_first_version_and_sets_current(): void
    {
        [$token] = $this->tenant('pl@amiw.test');

        $res = $this->withToken($token)->postJson('/api/v1/prompt-templates', [
            'name' => 'Summarizer', 'category' => 'writing', 'body' => 'Summarize: {{text}}',
            'variables' => ['text' => 'string'],
        ])->assertCreated();

        $res->assertJsonPath('data.name', 'Summarizer')
            ->assertJsonPath('data.visibility', 'private')
            ->assertJsonPath('data.current_version.version', 1)
            ->assertJsonPath('data.current_version.body', 'Summarize: {{text}}');

        $this->assertDatabaseCount('prompt_template_versions', 1);
    }

    public function test_add_version_increments_and_updates_current(): void
    {
        [$token] = $this->tenant('ver@amiw.test');
        $id = $this->withToken($token)->postJson('/api/v1/prompt-templates', [
            'name' => 'P', 'body' => 'v1 body',
        ])->json('data.id');

        $this->withToken($token)->postJson("/api/v1/prompt-templates/{$id}/versions", ['body' => 'v2 body'])
            ->assertOk()
            ->assertJsonPath('data.current_version.version', 2)
            ->assertJsonPath('data.current_version.body', 'v2 body');

        $this->assertDatabaseCount('prompt_template_versions', 2);
    }

    public function test_search_by_name_and_category_filter(): void
    {
        [$token] = $this->tenant('search@amiw.test');
        $this->withToken($token)->postJson('/api/v1/prompt-templates', ['name' => 'Email writer', 'category' => 'writing', 'body' => 'x']);
        $this->withToken($token)->postJson('/api/v1/prompt-templates', ['name' => 'SQL helper', 'category' => 'coding', 'body' => 'y']);

        $this->withToken($token)->getJson('/api/v1/prompt-templates?q=email')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/v1/prompt-templates?category=coding')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'SQL helper');
    }

    public function test_visibility_scoping_between_users_in_an_org(): void
    {
        [$tokenA, $userA] = $this->tenant('owner2@amiw.test');
        $orgId = $userA->current_organization_id;
        $userB = User::factory()->create(['current_organization_id' => $orgId]);
        $userA->currentOrganization->users()->attach($userB->id, ['role' => Role::Member->value, 'joined_at' => now()]);
        $tokenB = $userB->createToken('auth')->plainTextToken;

        // A: one private, one organization-wide.
        $this->withToken($tokenA)->postJson('/api/v1/prompt-templates', ['name' => 'Priv', 'body' => 'x', 'visibility' => 'private']);
        $this->withToken($tokenA)->postJson('/api/v1/prompt-templates', ['name' => 'Shared', 'body' => 'y', 'visibility' => 'organization']);

        // B sees only the org-wide one.
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->getJson('/api/v1/prompt-templates')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Shared');
    }

    public function test_non_owner_cannot_modify(): void
    {
        [$tokenA, $userA] = $this->tenant('a3@amiw.test');
        $orgId = $userA->current_organization_id;
        $userB = User::factory()->create(['current_organization_id' => $orgId]);
        $userA->currentOrganization->users()->attach($userB->id, ['role' => Role::Member->value, 'joined_at' => now()]);
        $tokenB = $userB->createToken('auth')->plainTextToken;

        $id = $this->withToken($tokenA)->postJson('/api/v1/prompt-templates', ['name' => 'Mine', 'body' => 'x', 'visibility' => 'organization'])->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->patchJson("/api/v1/prompt-templates/{$id}", ['name' => 'Hacked'])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->deleteJson("/api/v1/prompt-templates/{$id}")->assertNotFound();
    }
}
