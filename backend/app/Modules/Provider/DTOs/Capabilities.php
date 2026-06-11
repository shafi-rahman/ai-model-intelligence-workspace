<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Static capability declaration per driver. The gateway short-circuits an
 * unsupported method with ErrorCode::Unsupported before any round-trip.
 * See Spec 02 §6 for the provider capability matrix.
 */
final readonly class Capabilities
{
    public function __construct(
        public bool $chat = true,
        public bool $stream = true,
        public bool $embeddings = false,
        public bool $imageGenerate = false,
        public bool $vision = false,
        public bool $functionCalling = false,
        public bool $reasoning = false,
        public ?int $maxContext = null,
    ) {}
}
