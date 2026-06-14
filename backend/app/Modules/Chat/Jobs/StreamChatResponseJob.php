<?php

declare(strict_types=1);

namespace App\Modules\Chat\Jobs;

use App\Models\User;
use App\Modules\Chat\Actions\StreamChatMessageAction;
use App\Modules\Chat\Models\Chat;
use App\Modules\Organization\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs streaming generation off the request thread (PRD §12 queues). Sets the
 * tenant context explicitly — there's no request middleware in a queued job, so
 * the BelongsToOrganization scope would otherwise be inactive.
 */
class StreamChatResponseJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<int, array<string, mixed>>  $parts
     * @param  array<int, array<string, mixed>>  $attachments
     */
    public function __construct(
        public string $organizationId,
        public string $userId,
        public string $chatId,
        public array $parts,
        public array $attachments = [],
    ) {}

    public function handle(StreamChatMessageAction $action, TenantContext $tenant): void
    {
        $tenant->set($this->organizationId);

        try {
            $user = User::findOrFail($this->userId);
            $chat = Chat::findOrFail($this->chatId); // scoped to the org just set
            $action->execute($user, $chat, $this->parts, $this->attachments);
        } finally {
            $tenant->forget();
        }
    }
}
