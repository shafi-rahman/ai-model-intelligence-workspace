<?php

declare(strict_types=1);

namespace App\Modules\Provider\Contracts;

use App\Modules\Provider\DTOs\Capabilities;
use App\Modules\Provider\DTOs\ChatRequest;

/**
 * Contract every provider driver implements. The AI Gateway selects a driver,
 * injects the decrypted BYOK key via context, and consumes only normalized DTOs.
 *
 * Decision #8: all six methods are implemented across capable providers from day
 * one; a provider lacking a method throws ErrorCode::Unsupported.
 *
 * Full contract & DTO shapes: docs/specs/02_Provider_Interface.md
 *
 * Note: request/response DTOs for embeddings and image generation are stubbed as
 * the drivers are built out in Phase 1 (EmbeddingRequest/Response, ImageRequest/
 * Response). The chat/stream path is the Phase 1 critical path.
 */
interface ProviderDriver
{
    /** Discover models available for the authenticated key. */
    public function models(ProviderContext $ctx): array;

    /** Single (non-streaming) chat completion. Returns a ChatResponse. */
    public function chat(ChatRequest $req, ProviderContext $ctx): object;

    /**
     * Streaming chat. Yields StreamChunk events in the fixed order
     * start → delta* → (tool_call*) → usage → done (or → error). See Spec 02 §3.
     *
     * @return iterable<object>
     */
    public function stream(ChatRequest $req, ProviderContext $ctx): iterable;

    /** Vision = chat with image parts; separate method for capability clarity. */
    public function vision(ChatRequest $req, ProviderContext $ctx): object;

    /** Generate embeddings (decision #8: implemented now). */
    public function embeddings(object $req, ProviderContext $ctx): object;

    /** Generate images (decision #8: implemented now). */
    public function imageGenerate(object $req, ProviderContext $ctx): object;

    /** Static capability declaration — drives the unsupported-method short-circuit. */
    public function capabilities(): Capabilities;
}
