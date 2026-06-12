<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Provider\Support\ModelClassifier;
use PHPUnit\Framework\TestCase;

class ModelClassifierTest extends TestCase
{
    public function test_chat_models_are_capable(): void
    {
        foreach ([
            'gpt-4o',
            'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning',
            'meta/llama-3.3-70b-instruct',
            'mistralai/mistral-7b-instruct-v0.3',
            'microsoft/phi-3-vision-128k-instruct', // vision/VLM still chats
        ] as $key) {
            $this->assertTrue(ModelClassifier::isChatCapable($key), "{$key} should be chat-capable");
        }
    }

    public function test_non_chat_models_are_excluded(): void
    {
        foreach ([
            'text-embedding-3-small',
            'nvidia/llama-3.2-nv-embedqa-1b-v2',
            'nvidia/llama-3.2-nv-rerankqa-1b-v2',
            'nvidia/llama-3.1-nemoguard-8b-content-safety',
            'black-forest-labs/flux.1-dev',
            'nvidia/parakeet-ctc-1.1b-asr',
        ] as $key) {
            $this->assertFalse(ModelClassifier::isChatCapable($key), "{$key} should be excluded");
        }
    }
}
