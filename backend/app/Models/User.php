<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Enums\Role;
use App\Modules\Organization\Models\Organization;
use App\Modules\Provider\Models\ProviderKey;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'current_organization_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Orgs this user belongs to, with their RBAC role on the pivot. */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->withPivot(['role', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function ownedOrganizations(): HasMany
    {
        return $this->hasMany(Organization::class, 'owner_id');
    }

    /** The org context the user is currently acting within. */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    /** BYOK keys owned by this user (Spec 01 — strictly per-user). */
    public function providerKeys(): HasMany
    {
        return $this->hasMany(ProviderKey::class, 'owner_user_id');
    }

    /** The user's role in their active organization, if any. */
    public function roleInCurrentOrg(): ?Role
    {
        if (! $this->current_organization_id) {
            return null;
        }

        $membership = $this->organizations()
            ->where('organizations.id', $this->current_organization_id)
            ->first();

        return $membership ? Role::from($membership->pivot->role) : null;
    }

    /** @return array<int, Permission> */
    public function permissionsInCurrentOrg(): array
    {
        return $this->roleInCurrentOrg()?->permissions() ?? [];
    }

    public function hasPermissionInCurrentOrg(Permission $permission): bool
    {
        return $this->roleInCurrentOrg()?->hasPermission($permission) ?? false;
    }
}
