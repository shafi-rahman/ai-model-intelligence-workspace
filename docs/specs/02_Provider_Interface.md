# AMIW Spec 02 — Provider Interface & AI Gateway Contract

Status: Draft for review · Companion to PRD §10.

Goal: one normalized contract so the rest of the app never sees provider-specific
shapes. Each provider ships a driver implementing `ProviderDriver`; the AI Gateway
selects a driver, injects the decrypted BYOK key, and returns normalized DTOs.

---

## 1. The interface

```php
interface ProviderDriver
{
    public function models(ProviderContext $ctx): ModelList;          // discovery
    public function chat(ChatRequest $req, ProviderContext $ctx): ChatResponse;
    public function stream(ChatRequest $req, ProviderContext $ctx): iterable; // yields StreamChunk
    public function embeddings(EmbeddingRequest $req, ProviderContext $ctx): EmbeddingResponse;
    public function imageGenerate(ImageRequest $req, ProviderContext $ctx): ImageResponse;
    public function vision(ChatRequest $req, ProviderContext $ctx): ChatResponse; // vision = chat w/ image parts

    public function capabilities(): Capabilities; // static declaration
}
```

`ProviderContext` carries: decrypted API key, base_url override, org_id, timeout,
and an idempotency key.

---

## 2. Normalized DTOs

### ChatRequest
```
modelKey: string
messages: Message[]
temperature?: float        // judge calls force 0
maxTokens?: int
tools?: ToolDef[]          // normalized tool schema
stream: bool
metadata: { orgId, sourceType, sourceId }
```

### Message  (multi-part to support vision)
```
role: system|user|assistant|tool
parts: Part[]              // Part = { type: text|image|file, text?, url?, mimeType? }
toolCallId?: string
```

### ChatResponse
```
text: string
finishReason: stop|length|tool_call|content_filter|error
usage: Usage
toolCalls?: ToolCall[]
raw: object                // original payload, for debugging only
```

### StreamChunk  (the unified streaming event)
```
type: start | delta | tool_call | usage | done | error
deltaText?: string
usage?: Usage              // emitted on done; see streaming note
error?: NormalizedError
```

### Usage
```
inputTokens: int
outputTokens: int
// cost is NOT computed here — gateway computes via pricing table (Spec 01)
```

### ModelInfo / ModelList
Mirrors `models` table fields (Spec 01): modelKey, name, contextWindow,
input/output price (if provider supplies), capability flags, raw metadata.

### Capabilities
```
chat, stream, embeddings, imageGenerate, vision, functionCalling, reasoning : bool
maxContext?: int
```

---

## 3. Streaming normalization
Providers stream differently (OpenAI/Anthropic SSE deltas, Ollama NDJSON, etc.).
Each driver's `stream()` is a generator that **translates the native stream into
`StreamChunk` events** in this fixed order:
`start → delta* → (tool_call*) → usage → done` (or `→ error`).

Token usage arrives differently:
- If the provider emits usage on the final chunk → map into the `usage` chunk.
- If it does **not** (some streaming APIs omit it) → driver estimates output tokens
  via the provider's tokenizer and flags `usage.estimated = true`. Cost calc records
  the estimate flag.

The Gateway relays each `StreamChunk` to Laravel Reverb as the PRD §13 events
(`ResponseStarted`/`ResponseChunkReceived`/`ResponseCompleted`).

---

## 4. Error taxonomy (NormalizedError)
Every driver maps native errors to one normalized type:

| code | meaning | retryable | failover |
|---|---|---|---|
| `auth` | bad/expired key | no | no (mark key invalid) |
| `rate_limit` | 429 | yes (backoff) | yes after N |
| `timeout` | network/timeout | yes | yes |
| `server` | provider 5xx | yes | yes |
| `bad_request` | malformed/unsupported | no | no |
| `context_length` | prompt too long | no | no |
| `content_filter` | provider refused | no | no |
| `unsupported` | method not in capabilities | no | no |

`NormalizedError = { code, message, providerCode?, retryable, raw }`.

---

## 5. Retry & failover policy
- **Retry:** exponential backoff (250ms × 2^n, jitter), max 3 attempts, only for
  retryable codes. Idempotency key prevents double-charging on retry.
- **Failover (comparison/benchmark only):** N/A for single-model chat. In a
  comparison, a model that fails after retries records an `error` result and the run
  goes `partial` — it does **not** silently substitute another model (that would
  corrupt evaluation). Failover-to-alternate is a future routing feature, not MVP.
- **Per-result isolation:** one model failing never aborts sibling models in a run.

---

## 6. Capability matrix (declared, validated at discovery)
Not all 9 providers support all 6 methods. Calling an unsupported method returns
`unsupported` immediately (no provider round-trip). Initial declared support:

| provider | chat | stream | embeddings | image | vision | tools |
|---|---|---|---|---|---|---|
| OpenAI | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| Anthropic | ✅ | ✅ | ❌ | ❌ | ✅ | ✅ |
| Gemini | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| NVIDIA | ✅ | ✅ | ✅ | ❌ | ⚠️ | ⚠️ |
| OpenRouter | ✅ | ✅ | ⚠️ | ⚠️ | ⚠️ | ⚠️ |
| Ollama | ✅ | ✅ | ✅ | ❌ | ⚠️ | ⚠️ |
| DeepSeek | ✅ | ✅ | ❌ | ❌ | ❌ | ✅ |
| Groq | ✅ | ✅ | ❌ | ❌ | ❌ | ✅ |
| Mistral | ✅ | ✅ | ✅ | ❌ | ❌ | ✅ |

⚠️ = model-dependent; resolved per-model at discovery. (Verify each at build time —
this table is a starting assumption, not gospel.)

---

## 7. Non-functional limits (proposed — confirm)
- Max models per comparison: **5** (matches PRD §6 grid).
- Comparison fan-out concurrency per run: **5** parallel jobs.
- Per-org global in-flight provider calls: **20** (queue overflow → `comparison` queue).
- Request timeout: **60s** non-stream, **300s** stream idle timeout.
- Upload: **20MB**/file, types pdf/png/jpg/webp/txt/md (mapped to vision/file parts).

---

## 8. Decisions (signed off)
1. **Limits:** confirmed — 5 models/comparison, 5 parallel jobs/run, 20 in-flight calls/org. Raisable per-plan in Phase 5.
2. **OpenRouter:** one provider row; discovery expands all sub-models into the `models` table.
3. **Tool/function-calling:** deferred (lands with the Agent framework phase). The `tools` DTO field stays so nothing breaks later, but drivers don't execute tool loops in MVP.
4. **Embeddings + imageGenerate:** implement now across all capable providers — full 6-method driver coverage from day one. Providers lacking a method return `unsupported`.
