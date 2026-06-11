<?php

declare(strict_types=1);

namespace Tests\Feature\Provider;

use App\Modules\Provider\Drivers\OpenAiDriver;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Provider\Models\Provider;
use Tests\TestCase;

class ProviderDriverFactoryTest extends TestCase
{
    private function factory(): ProviderDriverFactory
    {
        return app(ProviderDriverFactory::class);
    }

    public function test_openai_compatible_providers_use_the_openai_driver(): void
    {
        $factory = $this->factory();

        foreach (['openai', 'nvidia', 'openrouter', 'deepseek', 'groq', 'mistral', 'ollama'] as $key) {
            $this->assertTrue($factory->supports($key), "{$key} should be supported");
            $provider = new Provider(['key' => $key, 'base_url' => 'https://x/v1']);
            $this->assertInstanceOf(OpenAiDriver::class, $factory->for($provider));
        }
    }

    public function test_providers_without_a_driver_are_unsupported(): void
    {
        $factory = $this->factory();

        foreach (['anthropic', 'gemini'] as $key) {
            $this->assertFalse($factory->supports($key));
        }

        $this->expectException(ProviderException::class);
        $factory->for(new Provider(['key' => 'anthropic']));
    }
}
