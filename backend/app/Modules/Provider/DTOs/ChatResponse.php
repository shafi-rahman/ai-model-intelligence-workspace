<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Normalized non-streaming chat result (Spec 02 §2).
 *
 * @param  array<int, mixed>  $toolCalls
 * @param  array<string, mixed>  $raw
 */
final readonly class ChatResponse
{
    public function __construct(
        public string $text,
        public string $finishReason,   // stop|length|tool_call|content_filter|error
        public Usage $usage,
        public array $toolCalls = [],
        public array $raw = [],
    ) {}
}
