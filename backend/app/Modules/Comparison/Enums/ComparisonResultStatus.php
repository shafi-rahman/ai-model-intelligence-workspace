<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Enums;

enum ComparisonResultStatus: string
{
    case Pending = 'pending';
    case Streaming = 'streaming';
    case Completed = 'completed';
    case Error = 'error';
}
