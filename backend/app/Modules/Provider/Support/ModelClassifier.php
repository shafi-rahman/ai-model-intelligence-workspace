<?php

declare(strict_types=1);

namespace App\Modules\Provider\Support;

/**
 * Heuristic to tell chat-capable models from non-chat ones (embeddings, rerankers,
 * reward/guard models, speech, image-gen, etc.) that providers list alongside chat
 * models. Keyword-based — intentionally conservative so vision/VLM chat models pass.
 */
final class ModelClassifier
{
    /** Substrings (lowercased) that mark a model as NOT a chat-completions model. */
    private const NON_CHAT = [
        'embed', 'rerank', 'reward', 'guard', 'safety', 'moderation',
        'ocr', 'retriev', 'asr', 'tts', 'speech', 'voice', 'riva',
        'diffusion', 'sdxl', 'flux', 'sana', 'stable-', 'vae', 'upscal',
        'parakeet', 'canary', 'codec', 'paddle', 'clip',
    ];

    public static function isChatCapable(string $modelKey): bool
    {
        $key = strtolower($modelKey);

        foreach (self::NON_CHAT as $needle) {
            if (str_contains($key, $needle)) {
                return false;
            }
        }

        return true;
    }
}
