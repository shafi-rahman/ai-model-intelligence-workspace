<?php

declare(strict_types=1);

namespace App\Modules\Chat\Support;

use App\Models\User;
use App\Modules\Chat\Models\Chat;
use App\Modules\Chat\Models\Message;
use App\Modules\Provider\Contracts\ProviderContext;
use App\Modules\Provider\Contracts\ProviderDriver;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\DTOs\Message as ProviderMessage;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the driver, BYOK context, and model for a chat, and builds the
 * normalized message history. Centralizes the "which key / which driver" logic
 * shared by the streaming and non-streaming send paths.
 */
final class ChatProviderResolver
{
    public function __construct(private readonly ProviderDriverFactory $factory) {}

    /**
     * @return array{driver: ProviderDriver, context: ProviderContext, model: AiModel}
     */
    public function resolve(User $user, Chat $chat): array
    {
        $model = $chat->model;
        if (! $model) {
            throw ValidationException::withMessages(['model' => 'This chat has no model selected.']);
        }

        $key = $user->providerKeys()
            ->where('provider_id', $model->provider_id)
            ->where('status', ProviderKeyStatus::Active)
            ->first();

        if (! $key) {
            throw ValidationException::withMessages([
                'provider' => 'You have no active API key for this model\'s provider.',
            ]);
        }

        return [
            'driver' => $this->factory->for($model->provider),
            'context' => $this->factory->contextFor($model->provider, $key->encrypted_key),
            'model' => $model,
        ];
    }

    /**
     * Normalized history in chronological order.
     *
     * @return array<int, ProviderMessage>
     */
    public function history(Chat $chat): array
    {
        return $chat->messages()
            ->orderBy('created_at')
            ->get()
            // Skip empty turns (e.g. assistant placeholders from interrupted streams)
            // so they don't pollute the model's context — unless they carry files.
            ->reject(fn (Message $m): bool => trim($this->textOf($m)) === '' && empty($m->attachments))
            ->map(fn (Message $m): ProviderMessage => new ProviderMessage($m->role, $this->partsFor($m)))
            ->values()
            ->all();
    }

    /**
     * The message's typed content plus any reference files expanded into provider
     * parts: text files become extra text parts, images become vision parts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function partsFor(Message $message): array
    {
        $parts = $message->content ?? [];

        foreach ($message->attachments ?? [] as $att) {
            if (($att['kind'] ?? 'text') === 'image' && ! empty($att['url'])) {
                $parts[] = ['type' => 'image', 'url' => $att['url']];
            } elseif (! empty($att['text'])) {
                $name = $att['name'] ?? 'file';
                $parts[] = ['type' => 'text', 'text' => "[Reference file: {$name}]\n".$att['text']];
            }
        }

        return $parts;
    }

    private function textOf(Message $message): string
    {
        return collect($message->content ?? [])->pluck('text')->filter()->implode('');
    }
}
