<?php

declare(strict_types=1);

namespace App\Modules\Provider\Actions;

use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\ProviderKey;
use App\Modules\Provider\Support\ModelClassifier;
use App\Modules\Provider\Support\ModelPricing;

/**
 * Discovers models from a provider (via the BYOK key's driver) and upserts them
 * into the `models` table. Returns the synced models. Pricing/context aren't set
 * here — discovery rarely returns them; they come from the pricing source.
 */
final class SyncProviderModelsAction
{
    public function __construct(private readonly ProviderDriverFactory $factory) {}

    /**
     * @return array<int, AiModel>
     */
    public function execute(ProviderKey $key): array
    {
        $provider = $key->provider;
        $driver = $this->factory->for($provider);
        $context = $this->factory->contextFor($provider, $key->encrypted_key);

        $synced = [];
        foreach ($driver->models($context) as $info) {
            // Skip non-chat models (embeddings, rerankers, speech, image-gen, …) so
            // they don't pollute the chat/comparison pickers.
            if (! ModelClassifier::isChatCapable($info->modelKey)) {
                continue;
            }

            // Prefer prices from discovery; fall back to the maintained reference.
            $price = ModelPricing::for($info->modelKey);

            $synced[] = AiModel::updateOrCreate(
                ['provider_id' => $provider->id, 'model_key' => $info->modelKey],
                [
                    'name' => $info->name,
                    'context_window' => $info->contextWindow,
                    'input_price' => $info->inputPrice ?? $price['input'] ?? null,
                    'output_price' => $info->outputPrice ?? $price['output'] ?? null,
                    'supports_vision' => $info->supportsVision,
                    'supports_images' => $info->supportsImages,
                    'supports_reasoning' => $info->supportsReasoning,
                    'supports_function_calling' => $info->supportsFunctionCalling,
                    'metadata' => $info->raw,
                    'last_synced_at' => now(),
                ],
            );
        }

        return $synced;
    }
}
