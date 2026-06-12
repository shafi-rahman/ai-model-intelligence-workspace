<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Models;

use App\Modules\Benchmark\Enums\BenchmarkRunStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BenchmarkRun extends Model
{
    use HasUuids;

    protected $fillable = ['benchmark_id', 'status', 'results', 'ran_at'];

    protected function casts(): array
    {
        return [
            'status' => BenchmarkRunStatus::class,
            'results' => 'array',
            'ran_at' => 'datetime',
        ];
    }

    public function benchmark(): BelongsTo
    {
        return $this->belongsTo(Benchmark::class);
    }
}
