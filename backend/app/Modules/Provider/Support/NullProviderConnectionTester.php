<?php

declare(strict_types=1);

namespace App\Modules\Provider\Support;

use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\DTOs\ConnectionTestResult;
use App\Modules\Provider\Models\Provider;

/**
 * Default tester used until a real driver-backed tester is bound. Performs no
 * network call and reports that verification is unavailable.
 */
final class NullProviderConnectionTester implements ProviderConnectionTester
{
    public function test(Provider $provider, #[\SensitiveParameter] string $apiKey): ConnectionTestResult
    {
        return ConnectionTestResult::unavailable();
    }
}
