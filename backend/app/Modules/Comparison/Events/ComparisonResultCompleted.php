<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** One model's result finished (completed or error) — updates its grid column. */
class ComparisonResultCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $comparisonId,
        public string $resultId,
        public string $status,
        public string $modelId,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("comparison.{$this->comparisonId}")];
    }

    public function broadcastAs(): string
    {
        return 'comparison.result';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['result_id' => $this->resultId, 'status' => $this->status, 'model_id' => $this->modelId];
    }
}
