<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Support;

use App\Models\User;
use App\Modules\Provider\DTOs\Usage;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Reporting\Models\CostLog;
use App\Modules\Reporting\Models\UsageLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Records a usage_log + cost_log for one provider call. organization_id is
 * auto-filled by the BelongsToOrganization scope (tenant context must be set —
 * request middleware in HTTP, explicit in jobs). Cost uses point-in-time model
 * prices (per 1K tokens); null prices yield 0 cost but still snapshot the rates.
 */
final class UsageRecorder
{
    public function record(
        User $user,
        AiModel $model,
        Usage $usage,
        Model $source,
        int $latencyMs,
        string $status = 'success',
    ): UsageLog {
        $log = UsageLog::create([
            'user_id' => $user->id,
            'provider_id' => $model->provider_id,
            'model_id' => $model->id,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'latency_ms' => $latencyMs,
            'status' => $status,
        ]);

        $input = $model->input_price !== null ? (float) $model->input_price : null;
        $output = $model->output_price !== null ? (float) $model->output_price : null;

        $cost = 0.0;
        if ($input !== null) {
            $cost += ($usage->inputTokens / 1000) * $input;
        }
        if ($output !== null) {
            $cost += ($usage->outputTokens / 1000) * $output;
        }

        CostLog::create([
            'usage_log_id' => $log->id,
            'unit_prices' => ['input' => $input, 'output' => $output],
            'cost' => round($cost, 6),
        ]);

        return $log;
    }
}
