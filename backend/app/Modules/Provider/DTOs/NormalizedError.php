<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

use App\Modules\Provider\Enums\ErrorCode;

/**
 * Normalized provider error (Spec 02 §4). `retryable` mirrors the code's policy.
 */
final readonly class NormalizedError
{
    public function __construct(
        public ErrorCode $code,
        public string $message,
        public ?string $providerCode = null,
        public array $raw = [],
    ) {}

    public function retryable(): bool
    {
        return $this->code->isRetryable();
    }
}
