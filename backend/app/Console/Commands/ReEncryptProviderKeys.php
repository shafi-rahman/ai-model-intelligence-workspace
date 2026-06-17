<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Provider\Models\ProviderKey;
use Illuminate\Console\Command;

/**
 * Re-encrypts every BYOK provider key with the CURRENT APP_KEY. Run after an
 * APP_KEY rotation: put the old key in APP_PREVIOUS_KEYS, deploy the new APP_KEY,
 * then run this — Laravel decrypts with a previous key and re-saving re-encrypts
 * with the current one. Once complete, APP_PREVIOUS_KEYS can be dropped.
 */
class ReEncryptProviderKeys extends Command
{
    protected $signature = 'amiw:reencrypt-keys {--dry-run : Report counts without writing}';

    protected $description = 'Re-encrypt stored BYOK provider keys with the current APP_KEY.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $count = 0;
        $failed = 0;

        // Spans all tenants — bypass the org global scope.
        ProviderKey::withoutGlobalScopes()->chunkById(100, function ($keys) use (&$count, &$failed, $dry): void {
            foreach ($keys as $key) {
                try {
                    $plain = $key->encrypted_key; // decrypts (current or APP_PREVIOUS_KEYS)
                    if (! $dry) {
                        $key->encrypted_key = $plain; // re-encrypts with current APP_KEY on save
                        $key->saveQuietly();
                    }
                    $count++;
                } catch (\Throwable $e) {
                    $failed++;
                    $this->error("Key {$key->id}: ".$e->getMessage());
                }
            }
        });

        $this->info(($dry ? '[dry-run] ' : '')."Re-encrypted {$count} key(s), {$failed} failure(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
