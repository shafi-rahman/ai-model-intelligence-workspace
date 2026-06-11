<?php

declare(strict_types=1);

namespace App\Modules\Provider\Contracts;

use App\Modules\Provider\DTOs\ConnectionTestResult;
use App\Modules\Provider\Models\Provider;

/**
 * Validates a BYOK key against its provider. The default binding is a no-op
 * (NullProviderConnectionTester); the real implementation lands with the provider
 * drivers and performs a lightweight authenticated call (e.g. list models).
 */
interface ProviderConnectionTester
{
    public function test(Provider $provider, #[\SensitiveParameter] string $apiKey): ConnectionTestResult;
}
