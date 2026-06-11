<?php

declare(strict_types=1);

namespace App\Modules\Chat\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** PRD §13 — final event with the completed message text and token usage. */
class ResponseCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $chatId,
        public string $messageId,
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("chat.{$this->chatId}")];
    }

    public function broadcastAs(): string
    {
        return 'response.completed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'message_id' => $this->messageId,
            'text' => $this->text,
            'usage' => ['input_tokens' => $this->inputTokens, 'output_tokens' => $this->outputTokens],
        ];
    }
}
