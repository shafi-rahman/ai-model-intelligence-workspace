<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Organization\Enums\Plan;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id', 'plan', 'status', 'stripe_subscription_id',
        'stripe_price_id', 'seats', 'trial_ends_at', 'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'seats' => 'integer',
            'trial_ends_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function active(): bool
    {
        return in_array($this->status, ['active', 'trialing'], true);
    }
}
