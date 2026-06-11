<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Judging + consensus finished — scores, winner, and consensus are available. */
class ComparisonJudged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public string $comparisonId,
        public string $runId,
        public ?string $winnerResultId,
    ) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("comparison.{$this->comparisonId}")];
    }

    public function broadcastAs(): string
    {
        return 'comparison.judged';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['run_id' => $this->runId, 'winner_result_id' => $this->winnerResultId];
    }
}
