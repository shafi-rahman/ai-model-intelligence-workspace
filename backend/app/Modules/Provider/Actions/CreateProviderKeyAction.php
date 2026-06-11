<?php

declare(strict_types=1);

namespace App\Modules\Provider\Actions;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\ProviderKey;

/**
 * Stores a BYOK key for the acting user in the active org. The plaintext secret is
 * encrypted at rest by the model's `encrypted` cast; only the last 4 chars are kept
 * in clear for display. organization_id is auto-filled by the tenant global scope.
 */
final class CreateProviderKeyAction
{
    /**
     * @param  array{provider_id: string, label: string, key: string}  $data
     */
    public function execute(User $user, array $data): ProviderKey
    {
        $secret = trim($data['key']);

        $key = new ProviderKey([
            'provider_id' => $data['provider_id'],
            'owner_user_id' => $user->id,
            'label' => $data['label'],
            'encrypted_key' => $secret,
            'last_four' => substr($secret, -4),
            'status' => ProviderKeyStatus::Active, // optimistic; live validation via /test
        ]);
        $key->save();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'provider_key.created',
            'target_type' => $key->getMorphClass(),
            'target_id' => $key->id,
            'metadata' => ['provider_id' => $key->provider_id, 'label' => $key->label],
        ]);

        return $key->load('provider');
    }
}
