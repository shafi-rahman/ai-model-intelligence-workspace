<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\BelongsToOrganization;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One row per provider call. `source` is polymorphic (message, comparison_result…).
 */
class UsageLog extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $fillable = [
        'organization_id', 'user_id', 'provider_id', 'model_id',
        'source_type', 'source_id', 'input_tokens', 'output_tokens', 'latency_ms', 'status',
    ];

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function costLog(): HasOne
    {
        return $this->hasOne(CostLog::class);
    }
}
