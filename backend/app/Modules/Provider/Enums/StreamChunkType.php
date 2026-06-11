<?php

declare(strict_types=1);

namespace App\Modules\Provider\Enums;

enum StreamChunkType: string
{
    case Start = 'start';
    case Delta = 'delta';
    case ToolCall = 'tool_call';
    case Usage = 'usage';
    case Done = 'done';
    case Error = 'error';
}
