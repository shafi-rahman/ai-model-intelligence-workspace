<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** PRD §13 — the whole run reached a terminal state (completed/partial/failed). */
class ComparisonCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $comparisonId,
        public string $runId,
        public string $status,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("comparison.{$this->comparisonId}")];
    }

    public function broadcastAs(): string
    {
        return 'comparison.completed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['run_id' => $this->runId, 'status' => $this->status];
    }
}
