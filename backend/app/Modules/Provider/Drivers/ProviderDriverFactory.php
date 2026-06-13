<?php

declare(strict_types=1);

namespace App\Modules\Provider\Drivers;

use App\Modules\Provider\Contracts\ProviderContext;
use App\Modules\Provider\Contracts\ProviderDriver;
use App\Modules\Provider\DTOs\NormalizedError;
use App\Modules\Provider\Enums\ErrorCode;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Provider\Models\Provider;
use App\Modules\Provider\Models\ProviderKey;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves a ProviderDriver for a provider (by catalog key) and builds the
 * ProviderContext (injecting the decrypted BYOK key + base URL). More providers
 * register here as their drivers are added.
 */
class ProviderDriverFactory
{
    /**
     * OpenAI-compatible providers reuse the OpenAI driver (same /v1 dialect:
     * Bearer auth, /models, /chat/completions). Anthropic and Gemini need their
     * own drivers and are intentionally absent until those are built.
     *
     * @var array<string, class-string<ProviderDriver>>
     */
    private array $drivers = [
        'openai' => OpenAiDriver::class,
        'nvidia' => OpenAiDriver::class,
        'openrouter' => OpenAiDriver::class,
        'deepseek' => OpenAiDriver::class,
        'groq' => OpenAiDriver::class,
        'mistral' => OpenAiDriver::class,
        'ollama' => OpenAiDriver::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function supports(string $providerKey): bool
    {
        return isset($this->drivers[$providerKey]);
    }

    public function for(Provider $provider): ProviderDriver
    {
        $class = $this->drivers[$provider->key] ?? null;

        if ($class === null) {
            throw new ProviderException(new NormalizedError(
                code: ErrorCode::Unsupported,
                message: "No driver registered for provider [{$provider->key}].",
            ));
        }

        return $this->container->make($class);
    }

    public function contextFor(Provider $provider, #[\SensitiveParameter] string $apiKey, int $timeout = 180): ProviderContext
    {
        return new ProviderContext(
            apiKey: $apiKey,
            organizationId: '',
            baseUrl: $provider->base_url,
            timeoutSeconds: $timeout,
        );
    }

    /** Build the context for a stored key, decrypting the secret. */
    public function contextForKey(ProviderKey $key, int $timeout = 60): ProviderContext
    {
        return $this->contextFor($key->provider, $key->encrypted_key, $timeout);
    }
}
