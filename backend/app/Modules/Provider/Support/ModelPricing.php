<?php

declare(strict_types=1);

namespace App\Modules\Provider\Support;

/**
 * Maintained reference pricing (USD per 1,000 tokens), since providers rarely
 * return prices from discovery (Spec 01). Matched by case-insensitive substring,
 * FIRST match wins — so list specific keys before general ones.
 *
 * ⚠️ Approximate public list prices; review/update as providers change them.
 * Cost is snapshotted per call into cost_logs.unit_prices, so editing this table
 * only affects future usage.
 */
final class ModelPricing
{
    /** @var array<string, array{0: float, 1: float}>  needle => [input, output] per 1K */
    private const PRICES = [
        // OpenAI
        'gpt-4o-mini' => [0.00015, 0.0006],
        'gpt-4o' => [0.0025, 0.01],
        'gpt-4-turbo' => [0.01, 0.03],
        'gpt-4' => [0.03, 0.06],
        'gpt-3.5' => [0.0005, 0.0015],
        'o1-mini' => [0.0011, 0.0044],
        'o1-preview' => [0.015, 0.06],
        // Anthropic
        'claude-3-5-haiku' => [0.0008, 0.004],
        'claude-3-haiku' => [0.00025, 0.00125],
        'claude-3-5-sonnet' => [0.003, 0.015],
        'claude-3-7-sonnet' => [0.003, 0.015],
        'claude-3-opus' => [0.015, 0.075],
        'opus' => [0.015, 0.075],
        'sonnet' => [0.003, 0.015],
        'haiku' => [0.0008, 0.004],
        // Google
        'gemini-1.5-flash' => [0.000075, 0.0003],
        'gemini-2.0-flash' => [0.0001, 0.0004],
        'gemini-1.5-pro' => [0.00125, 0.005],
        'gemini' => [0.00125, 0.005],
        // Meta Llama (NVIDIA/Groq/OpenRouter-style hosted rates)
        'llama-3.1-405b' => [0.005, 0.016],
        'llama-3.3-70b' => [0.00088, 0.00088],
        'llama-3.1-70b' => [0.00088, 0.00088],
        'llama-3.1-8b' => [0.00018, 0.00018],
        'llama-3.2-3b' => [0.00006, 0.00006],
        // NVIDIA
        'nemotron' => [0.0009, 0.0009],
        // Mistral
        'mistral-large' => [0.002, 0.006],
        'mixtral-8x7b' => [0.0006, 0.0006],
        'mistral-7b' => [0.0002, 0.0002],
        // DeepSeek / Qwen
        'deepseek' => [0.00027, 0.0011],
        'qwen' => [0.0009, 0.0009],
    ];

    /**
     * @return array{input: float, output: float}|null
     */
    public static function for(string $modelKey): ?array
    {
        $key = strtolower($modelKey);

        foreach (self::PRICES as $needle => $price) {
            if (str_contains($key, $needle)) {
                return ['input' => $price[0], 'output' => $price[1]];
            }
        }

        return null;
    }
}
