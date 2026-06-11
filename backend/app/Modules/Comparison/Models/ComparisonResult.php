<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Models;

use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ComparisonResult extends Model
{
    use HasUuids;

    protected $fillable = [
        'comparison_run_id', 'model_id', 'status', 'response', 'error',
        'input_tokens', 'output_tokens', 'latency_ms', 'cost',
    ];

    protected function casts(): array
    {
        return [
            'status' => ComparisonResultStatus::class,
            'error' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
            'cost' => 'decimal:6',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ComparisonRun::class, 'comparison_run_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id');
    }

    public function judgeResult(): HasOne
    {
        return $this->hasOne(JudgeResult::class)->latest('created_at');
    }
}
