<?php

declare(strict_types=1);

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Organization\Enums\Role;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Onboarding: create the user, auto-create their organization, make them owner,
 * and set it as their active org context. Atomic — all or nothing.
 */
final class RegisterUserAction
{
    /**
     * @param  array{name: string, email: string, password: string, organization_name?: string|null}  $data
     */
    public function execute(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'], // hashed via cast
            ]);

            $orgName = $data['organization_name'] ?? "{$data['name']}'s Workspace";

            $organization = Organization::create([
                'name' => $orgName,
                'slug' => Str::slug($orgName).'-'.Str::lower(Str::random(6)),
                'owner_id' => $user->id,
            ]);

            $organization->users()->attach($user->id, [
                'role' => Role::Owner->value,
                'joined_at' => now(),
            ]);

            $user->forceFill(['current_organization_id' => $organization->id])->save();

            return $user->load('currentOrganization');
        });
    }
}
