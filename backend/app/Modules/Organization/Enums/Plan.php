<?php

declare(strict_types=1);

namespace App\Modules\Organization\Enums;

enum Plan: string
{
    case Free = 'free';
    case Pro = 'pro';
    case Team = 'team';
    case Enterprise = 'enterprise';
}
