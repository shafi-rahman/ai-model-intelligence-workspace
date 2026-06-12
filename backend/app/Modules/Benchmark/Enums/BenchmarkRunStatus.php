<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Enums;

enum BenchmarkRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
