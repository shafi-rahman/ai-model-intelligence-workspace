<?php

declare(strict_types=1);

namespace App\Modules\Provider\Support;

use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\DTOs\ConnectionTestResult;
use App\Modules\Provider\Enums\ErrorCode;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Provider\Models\Provider;

/**
 * Validates a key with a lightweight authenticated call (list models) via the
 * provider's driver. Providers without a driver yet report "unavailable".
 *
 * verified=true  → key works
 * verified=false → key is definitively bad (auth / bad request)
 * verified=null  → inconclusive (transient: rate limit, timeout, server) or no driver
 */
final class DriverConnectionTester implements ProviderConnectionTester
{
    public function __construct(private readonly ProviderDriverFactory $factory) {}

    public function test(Provider $provider, #[\SensitiveParameter] string $apiKey): ConnectionTestResult
    {
        if (! $this->factory->supports($provider->key)) {
            return ConnectionTestResult::unavailable();
        }

        $driver = $this->factory->for($provider);
        $context = $this->factory->contextFor($provider, $apiKey, timeout: 15);

        try {
            $driver->models($context);

            return new ConnectionTestResult(true, 'Connection successful.');
        } catch (ProviderException $e) {
            return match ($e->error->code) {
                ErrorCode::Auth => new ConnectionTestResult(false, 'Invalid API key.'),
                ErrorCode::BadRequest, ErrorCode::Unsupported => new ConnectionTestResult(false, $e->error->message),
                // Transient — can't conclude the key is bad.
                default => new ConnectionTestResult(null, 'Could not verify right now: '.$e->error->message),
            };
        }
    }
}
