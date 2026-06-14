<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Resources;

use App\Modules\Comparison\Models\ComparisonRun;
use App\Support\MessageAttachments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ComparisonRun */
class ComparisonRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prompt' => $this->prompt,
            'attachments' => MessageAttachments::meta($this->attachments),
            'status' => $this->status->value,
            'winner_result_id' => $this->winner_result_id,
            'consensus' => $this->consensus,
            'started_at' => $this->started_at,
            'completed_at' => $this->completed_at,
            'results' => ComparisonResultResource::collection($this->whenLoaded('results')),
        ];
    }
}
