<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * @param  array<int, string>  $images  URLs or base64 payloads, per provider
 * @param  array<string, mixed>  $raw
 */
final readonly class ImageResponse
{
    public function __construct(
        public array $images,
        public array $raw = [],
    ) {}
}
