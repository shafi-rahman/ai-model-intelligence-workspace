<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * A discovered model. Mirrors the `models` table (Spec 01). Pricing/context are
 * usually null from discovery (providers rarely return them) and filled from the
 * maintained pricing source.
 *
 * @param  array<string, mixed>  $raw
 */
final readonly class ModelInfo
{
    public function __construct(
        public string $modelKey,
        public string $name,
        public ?int $contextWindow = null,
        public ?float $inputPrice = null,
        public ?float $outputPrice = null,
        public bool $supportsVision = false,
        public bool $supportsImages = false,
        public bool $supportsReasoning = false,
        public bool $supportsFunctionCalling = false,
        public array $raw = [],
    ) {}
}
