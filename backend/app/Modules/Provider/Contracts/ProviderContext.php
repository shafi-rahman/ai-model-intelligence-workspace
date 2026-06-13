<?php

declare(strict_types=1);

namespace App\Modules\Provider\Contracts;

/**
 * Carries per-call context into a driver: the decrypted BYOK key, optional base
 * URL override (e.g. self-hosted Ollama), tenant/timeout, and an idempotency key
 * that prevents double-charging on retry. See Spec 02 §1.
 */
final readonly class ProviderContext
{
    public function __construct(
        public string $apiKey,
        public string $organizationId,
        public ?string $baseUrl = null,
        // Generous default — reasoning models can take well over a minute to reply.
        public int $timeoutSeconds = 180,
        public ?string $idempotencyKey = null,
    ) {}
}
