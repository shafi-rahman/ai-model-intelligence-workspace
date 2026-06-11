<?php

declare(strict_types=1);

namespace App\Modules\Provider\Exceptions;

use App\Modules\Provider\DTOs\NormalizedError;
use RuntimeException;

/**
 * Carries a NormalizedError so callers (gateway, jobs, UI) can branch on a stable
 * error code rather than provider-specific strings.
 */
final class ProviderException extends RuntimeException
{
    public function __construct(public readonly NormalizedError $error)
    {
        parent::__construct($error->message);
    }
}
