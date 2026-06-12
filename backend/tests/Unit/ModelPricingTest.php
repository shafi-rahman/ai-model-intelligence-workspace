<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Provider\Support\ModelPricing;
use PHPUnit\Framework\TestCase;

class ModelPricingTest extends TestCase
{
    public function test_specific_keys_win_over_general(): void
    {
        // gpt-4o-mini must not be priced as gpt-4o.
        $this->assertSame(['input' => 0.00015, 'output' => 0.0006], ModelPricing::for('gpt-4o-mini'));
        $this->assertSame(['input' => 0.0025, 'output' => 0.01], ModelPricing::for('gpt-4o'));
    }

    public function test_matches_provider_prefixed_keys(): void
    {
        $this->assertSame(['input' => 0.0009, 'output' => 0.0009], ModelPricing::for('nvidia/nemotron-3-nano-omni-30b-a3b-reasoning'));
        $this->assertSame(['input' => 0.00088, 'output' => 0.00088], ModelPricing::for('meta/llama-3.3-70b-instruct'));
    }

    public function test_unknown_model_has_no_price(): void
    {
        $this->assertNull(ModelPricing::for('some-unknown-model-xyz'));
    }
}
