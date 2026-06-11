<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * @param  array<int, array<int, float>>  $embeddings  one vector per input
 */
final readonly class EmbeddingResponse
{
    public function __construct(
        public array $embeddings,
        public Usage $usage,
    ) {}
}
