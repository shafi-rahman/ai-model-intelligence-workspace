<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Models\AuditLog;
use App\Modules\Organization\Actions\AddOrganizationMember;
use App\Modules\Organization\Enums\Role;
use App\Modules\Organization\Http\Requests\AddMemberRequest;
use App\Modules\Organization\Http\Resources\MemberResource;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class OrganizationMemberController
{
    /** Any member may view the roster. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return MemberResource::collection($this->org($request)->users()->get());
    }

    public function store(AddMemberRequest $request, AddOrganizationMember $action): JsonResponse
    {
        $action->execute(
            $this->org($request),
            $request->user(),
            (string) $request->string('email'),
            Role::from((string) $request->string('role')),
        );

        return response()->json(['message' => 'Member added.'], 201);
    }

    public function updateRole(Request $request, string $user): JsonResponse
    {
        $request->validate(['role' => ['required', 'in:admin,manager,member,viewer']]);
        $org = $this->org($request);
        $this->guardNotOwner($org, $user);

        $org->users()->updateExistingPivot($user, ['role' => $request->string('role')]);
        $this->audit($request, 'member.role_changed', $user, ['role' => (string) $request->string('role')]);

        return response()->json(['message' => 'Role updated.']);
    }

    public function destroy(Request $request, string $user): JsonResponse
    {
        $org = $this->org($request);
        $this->guardNotOwner($org, $user);

        if ($user === $request->user()->id) {
            throw ValidationException::withMessages(['user' => 'You cannot remove yourself.']);
        }

        $org->users()->detach($user);
        $this->audit($request, 'member.removed', $user, []);

        return response()->json(['message' => 'Member removed.']);
    }

    private function org(Request $request): Organization
    {
        return Organization::findOrFail($request->user()->current_organization_id);
    }

    /** The owner cannot be modified or removed via the members API. */
    private function guardNotOwner(Organization $org, string $userId): void
    {
        if ($org->owner_id === $userId) {
            throw ValidationException::withMessages(['user' => 'The organization owner cannot be changed here.']);
        }

        if (! $org->users()->where('users.id', $userId)->exists()) {
            abort(404, 'Member not found.');
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(Request $request, string $action, string $targetUser, array $metadata): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'target_type' => $request->user()->getMorphClass(),
            'target_id' => $targetUser,
            'metadata' => $metadata,
        ]);
    }
}
