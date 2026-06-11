<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Models;

use App\Modules\Provider\Models\AiModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JudgeResult extends Model
{
    use HasUuids;

    protected $fillable = [
        'comparison_result_id', 'judge_model_id', 'rubric_version',
        'accuracy', 'completeness', 'structure', 'creativity', 'reasoning',
        'overall', 'rationale', 'self_judged',
    ];

    protected function casts(): array
    {
        return [
            'accuracy' => 'integer',
            'completeness' => 'integer',
            'structure' => 'integer',
            'creativity' => 'integer',
            'reasoning' => 'integer',
            'overall' => 'integer',
            'self_judged' => 'boolean',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(ComparisonResult::class, 'comparison_result_id');
    }

    public function judgeModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'judge_model_id');
    }
}
