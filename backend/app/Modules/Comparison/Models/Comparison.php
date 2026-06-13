<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comparison extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'project_id', 'created_by', 'title', 'prompt', 'model_ids'];

    protected function casts(): array
    {
        return ['model_ids' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Conversation turns, oldest first. */
    public function runs(): HasMany
    {
        return $this->hasMany(ComparisonRun::class)->orderBy('created_at');
    }

    public function latestRun(): HasOne
    {
        // Ordered hasOne (newest first) — avoids latestOfMany's MAX(uuid) tiebreaker,
        // which Postgres rejects. Eager loading takes the first row per parent.
        return $this->hasOne(ComparisonRun::class)->latest('created_at');
    }
}
