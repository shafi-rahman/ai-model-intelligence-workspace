<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Token usage for a provider call. Cost is NOT computed here — the gateway
 * computes it via the pricing table (Spec 01). See Spec 02 §3 for the
 * `estimated` flag (set when a streaming provider omits usage).
 */
final readonly class Usage
{
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
        public bool $estimated = false,
    ) {}
}
