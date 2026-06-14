<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Models;

use App\Modules\Comparison\Enums\ComparisonRunStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Scoped to a tenant via its comparison (no own organization_id).
 */
class ComparisonRun extends Model
{
    use HasUuids;

    protected $fillable = ['comparison_id', 'prompt', 'attachments', 'status', 'winner_result_id', 'consensus', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return [
            'status' => ComparisonRunStatus::class,
            'attachments' => 'array',
            'consensus' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(Comparison::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(ComparisonResult::class);
    }
}
