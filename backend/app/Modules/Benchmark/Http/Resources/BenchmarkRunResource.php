<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Http\Resources;

use App\Modules\Benchmark\Models\BenchmarkRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BenchmarkRun */
class BenchmarkRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'results' => $this->results,
            'ran_at' => $this->ran_at,
            'created_at' => $this->created_at,
        ];
    }
}
