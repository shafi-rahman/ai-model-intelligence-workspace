<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Resources;

use App\Modules\Comparison\Models\Comparison;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Comparison */
class ComparisonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'prompt' => $this->prompt,
            'model_ids' => $this->model_ids,
            'created_at' => $this->created_at,
            'latest_run' => new ComparisonRunResource($this->whenLoaded('latestRun')),
            'runs' => ComparisonRunResource::collection($this->whenLoaded('runs')),
        ];
    }
}
