<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Enums;

enum ComparisonRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Partial = 'partial';    // some models errored
    case Completed = 'completed';
    case Failed = 'failed';      // all models errored

    public function isTerminal(): bool
    {
        return in_array($this, [self::Partial, self::Completed, self::Failed], true);
    }
}
