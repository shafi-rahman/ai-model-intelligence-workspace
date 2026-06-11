<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Resources;

use App\Modules\Comparison\Models\ComparisonResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ComparisonResult */
class ComparisonResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'model_id' => $this->model_id,
            'model_name' => $this->model?->name,
            'provider_name' => $this->model?->provider?->name,
            'status' => $this->status->value,
            'response' => $this->response,
            'error' => $this->error,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'latency_ms' => $this->latency_ms,
            'cost' => $this->cost,
            'judge' => $this->whenLoaded('judgeResult', fn () => $this->judgeResult ? new JudgeResultResource($this->judgeResult) : null),
        ];
    }
}
