<?php

declare(strict_types=1);

namespace App\Modules\Provider\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\BelongsToOrganization;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * BYOK credential — encrypted at rest, strictly per-user (Spec 01, decision #2).
 * `encrypted_key` uses the `encrypted` cast (AES-256 via Laravel Crypt).
 */
class ProviderKey extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    protected $fillable = [
        'organization_id', 'provider_id', 'owner_user_id',
        'label', 'encrypted_key', 'last_four', 'status', 'last_validated_at',
    ];

    protected $hidden = ['encrypted_key'];

    protected function casts(): array
    {
        return [
            'encrypted_key' => 'encrypted',
            'status' => ProviderKeyStatus::class,
            'last_validated_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
