<?php

declare(strict_types=1);

namespace App\Modules\Provider\Contracts;

use App\Modules\Provider\DTOs\Capabilities;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\ChatResponse;
use App\Modules\Provider\DTOs\EmbeddingRequest;
use App\Modules\Provider\DTOs\EmbeddingResponse;
use App\Modules\Provider\DTOs\ImageRequest;
use App\Modules\Provider\DTOs\ImageResponse;
use App\Modules\Provider\DTOs\ModelInfo;
use App\Modules\Provider\DTOs\StreamChunk;

/**
 * Contract every provider driver implements. The AI Gateway selects a driver,
 * injects the decrypted BYOK key via context, and consumes only normalized DTOs.
 *
 * Decision #8: all six methods are implemented across capable providers from day
 * one; a provider lacking a method throws ProviderException(ErrorCode::Unsupported).
 *
 * Full contract & DTO shapes: docs/specs/02_Provider_Interface.md
 */
interface ProviderDriver
{
    /**
     * Discover models available for the authenticated key.
     *
     * @return array<int, ModelInfo>
     */
    public function models(ProviderContext $ctx): array;

    /** Single (non-streaming) chat completion. */
    public function chat(ChatRequest $req, ProviderContext $ctx): ChatResponse;

    /**
     * Streaming chat. Yields StreamChunk events in the fixed order
     * start → delta* → (tool_call*) → usage → done (or → error). See Spec 02 §3.
     *
     * @return iterable<StreamChunk>
     */
    public function stream(ChatRequest $req, ProviderContext $ctx): iterable;

    /** Vision = chat with image parts; separate method for capability clarity. */
    public function vision(ChatRequest $req, ProviderContext $ctx): ChatResponse;

    /** Generate embeddings (decision #8: implemented now). */
    public function embeddings(EmbeddingRequest $req, ProviderContext $ctx): EmbeddingResponse;

    /** Generate images (decision #8: implemented now). */
    public function imageGenerate(ImageRequest $req, ProviderContext $ctx): ImageResponse;

    /** Static capability declaration — drives the unsupported-method short-circuit. */
    public function capabilities(): Capabilities;
}
