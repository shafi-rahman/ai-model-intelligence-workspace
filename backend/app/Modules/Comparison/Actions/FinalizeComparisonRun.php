<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Enums\ComparisonRunStatus;
use App\Modules\Comparison\Models\ComparisonRun;
use Illuminate\Support\Facades\DB;

/**
 * Transitions a run to its terminal status once every result has settled. Locks
 * the row so concurrent fan-out jobs finalize exactly once. Returns true only for
 * the job that performed the transition (so it alone broadcasts completion).
 */
final class FinalizeComparisonRun
{
    public function execute(ComparisonRun $run): bool
    {
        return DB::transaction(function () use ($run): bool {
            $locked = ComparisonRun::lockForUpdate()->find($run->id);

            if ($locked === null || $locked->status->isTerminal()) {
                return false;
            }

            $stillPending = $locked->results()
                ->whereIn('status', [ComparisonResultStatus::Pending->value, ComparisonResultStatus::Streaming->value])
                ->count();

            if ($stillPending > 0) {
                return false;
            }

            $total = $locked->results()->count();
            $errors = $locked->results()->where('status', ComparisonResultStatus::Error->value)->count();

            $status = match (true) {
                $errors === 0 => ComparisonRunStatus::Completed,
                $errors === $total => ComparisonRunStatus::Failed,
                default => ComparisonRunStatus::Partial,
            };

            $locked->update(['status' => $status, 'completed_at' => now()]);

            return true;
        });
    }
}
