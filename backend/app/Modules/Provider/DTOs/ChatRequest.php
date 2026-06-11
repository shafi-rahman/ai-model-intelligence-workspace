<?php

declare(strict_types=1);

namespace App\Modules\Provider\DTOs;

/**
 * Normalized chat request sent to any ProviderDriver. See Spec 02 §2.
 *
 * @param array<int, Message> $messages
 * @param array<int, array<string, mixed>>|null $tools  Normalized tool defs (deferred; field kept per decision #7)
 * @param array<string, mixed> $metadata               { orgId, sourceType, sourceId }
 */
final readonly class ChatRequest
{
    public function __construct(
        public string $modelKey,
        public array $messages,
        public bool $stream = false,
        public ?float $temperature = null,   // judge calls force 0 (Spec 03)
        public ?int $maxTokens = null,
        public ?array $tools = null,
        public array $metadata = [],
    ) {}
}
