<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

use App\Modules\Provider\Enums\StreamChunkType;

/**
 * Unified streaming event. Drivers emit these in the fixed order
 * start → delta* → (tool_call*) → usage → done (or → error). See Spec 02 §3.
 */
final readonly class StreamChunk
{
    public function __construct(
        public StreamChunkType $type,
        public ?string $deltaText = null,
        public ?Usage $usage = null,
        public ?NormalizedError $error = null,
    ) {}

    public static function start(): self
    {
        return new self(StreamChunkType::Start);
    }

    public static function delta(string $text): self
    {
        return new self(StreamChunkType::Delta, deltaText: $text);
    }

    public static function usage(Usage $usage): self
    {
        return new self(StreamChunkType::Usage, usage: $usage);
    }

    public static function done(): self
    {
        return new self(StreamChunkType::Done);
    }

    public static function error(NormalizedError $error): self
    {
        return new self(StreamChunkType::Error, error: $error);
    }
}
