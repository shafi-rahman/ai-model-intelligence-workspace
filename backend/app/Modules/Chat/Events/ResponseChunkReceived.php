<?php

declare(strict_types=1);

namespace App\Modules\Chat\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** PRD §13 — one streamed delta. Broadcast immediately to preserve order. */
class ResponseChunkReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $chatId,
        public string $messageId,
        public string $delta,
        public int $index,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("chat.{$this->chatId}")];
    }

    public function broadcastAs(): string
    {
        return 'response.chunk';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['message_id' => $this->messageId, 'delta' => $this->delta, 'index' => $this->index];
    }
}
