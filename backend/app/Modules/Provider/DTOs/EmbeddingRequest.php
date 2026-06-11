<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * @param  array<int, string>  $input
 */
final readonly class EmbeddingRequest
{
    public function __construct(
        public string $modelKey,
        public array $input,
    ) {}
}
