<?php

declare(strict_types=1);

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Organization\Enums\Plan;
use App\Modules\Project\Models\Project;
use App\Modules\Provider\Models\ProviderKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tenant root. NOT org-scoped itself (its id IS the tenant). See Spec 01.
 */
class Organization extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['name', 'slug', 'owner_id', 'plan', 'settings', 'stripe_customer_id'];

    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'settings' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** Members + their RBAC role via the organization_user pivot. */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['role', 'invited_by', 'joined_at'])
            ->withTimestamps();
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function providerKeys(): HasMany
    {
        return $this->hasMany(ProviderKey::class);
    }
}
