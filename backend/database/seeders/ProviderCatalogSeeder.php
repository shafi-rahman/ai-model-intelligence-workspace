<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Provider\Models\Provider;
use Illuminate\Database\Seeder;

/**
 * Seeds the global provider catalog. Capability flags follow the Spec 02 §6 matrix
 * (⚠️ model-dependent capabilities default to false and are refined at discovery).
 * Idempotent — safe to re-run.
 */
class ProviderCatalogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->providers() as $provider) {
            Provider::updateOrCreate(
                ['key' => $provider['key']],
                [
                    'name' => $provider['name'],
                    'base_url' => $provider['base_url'],
                    'capabilities' => $provider['capabilities'],
                    'enabled' => true,
                ],
            );
        }
    }

    /**
     * @return array<int, array{key: string, name: string, base_url: string, capabilities: array<string, bool>}>
     */
    private function providers(): array
    {
        // [chat, stream, embeddings, imageGenerate, vision, functionCalling]
        $caps = fn (bool $emb, bool $img, bool $vis, bool $fn): array => [
            'chat' => true,
            'stream' => true,
            'embeddings' => $emb,
            'imageGenerate' => $img,
            'vision' => $vis,
            'functionCalling' => $fn,
        ];

        return [
            ['key' => 'openai', 'name' => 'OpenAI', 'base_url' => 'https://api.openai.com/v1', 'capabilities' => $caps(true, true, true, true)],
            ['key' => 'anthropic', 'name' => 'Anthropic', 'base_url' => 'https://api.anthropic.com/v1', 'capabilities' => $caps(false, false, true, true)],
            ['key' => 'gemini', 'name' => 'Google Gemini', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta', 'capabilities' => $caps(true, true, true, true)],
            ['key' => 'nvidia', 'name' => 'NVIDIA NIM', 'base_url' => 'https://integrate.api.nvidia.com/v1', 'capabilities' => $caps(true, false, false, false)],
            ['key' => 'openrouter', 'name' => 'OpenRouter', 'base_url' => 'https://openrouter.ai/api/v1', 'capabilities' => $caps(false, false, false, false)],
            ['key' => 'ollama', 'name' => 'Ollama', 'base_url' => 'http://localhost:11434/v1', 'capabilities' => $caps(true, false, false, false)],
            ['key' => 'deepseek', 'name' => 'DeepSeek', 'base_url' => 'https://api.deepseek.com/v1', 'capabilities' => $caps(false, false, false, true)],
            ['key' => 'groq', 'name' => 'Groq', 'base_url' => 'https://api.groq.com/openai/v1', 'capabilities' => $caps(false, false, false, true)],
            ['key' => 'mistral', 'name' => 'Mistral', 'base_url' => 'https://api.mistral.ai/v1', 'capabilities' => $caps(true, false, false, true)],
        ];
    }
}
