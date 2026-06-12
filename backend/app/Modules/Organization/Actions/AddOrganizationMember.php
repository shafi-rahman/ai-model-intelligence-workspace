<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Organization\Enums\Role;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\PlanLimits;
use Illuminate\Validation\ValidationException;

/**
 * Adds an existing user to an organization (admin-driven). Enforces the plan's
 * member cap. Full email-invite-with-signup is a later enhancement.
 */
final class AddOrganizationMember
{
    public function execute(Organization $org, User $actor, string $email, Role $role): User
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => 'No user with that email — they must register first.']);
        }

        if ($org->users()->where('users.id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'That user is already a member.']);
        }

        $max = PlanLimits::maxMembers($org->plan);
        if ($max !== null && $org->users()->count() >= $max) {
            abort(403, "Your {$org->plan->value} plan allows up to {$max} members. Upgrade to add more.");
        }

        $org->users()->attach($user->id, [
            'role' => $role->value,
            'invited_by' => $actor->id,
            'joined_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'member.added',
            'target_type' => $user->getMorphClass(),
            'target_id' => $user->id,
            'metadata' => ['role' => $role->value, 'email' => $email],
        ]);

        return $user;
    }
}
