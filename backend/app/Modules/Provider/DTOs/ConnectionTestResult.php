<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Outcome of validating a BYOK key against its provider.
 * `verified` is null when testing was not actually performed (no driver yet).
 */
final readonly class ConnectionTestResult
{
    public function __construct(
        public ?bool $verified,
        public string $message,
    ) {}

    public static function unavailable(): self
    {
        return new self(null, 'Live connection testing will be available once the provider driver is installed.');
    }
}
