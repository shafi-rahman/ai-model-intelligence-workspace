<?php

declare(strict_types=1);

namespace App\Modules\Provider\Enums;

enum ProviderKeyStatus: string
{
    case Active = 'active';
    case Invalid = 'invalid';
    case Revoked = 'revoked';
}
