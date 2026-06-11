<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

final readonly class ImageRequest
{
    public function __construct(
        public string $modelKey,
        public string $prompt,
        public int $n = 1,
        public string $size = '1024x1024',
    ) {}
}
