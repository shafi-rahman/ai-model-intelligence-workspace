<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Http\Resources;

use App\Modules\Benchmark\Models\Benchmark;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Benchmark */
class BenchmarkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'config' => $this->config,
            'created_at' => $this->created_at,
            'runs' => BenchmarkRunResource::collection($this->whenLoaded('runs')),
        ];
    }
}
