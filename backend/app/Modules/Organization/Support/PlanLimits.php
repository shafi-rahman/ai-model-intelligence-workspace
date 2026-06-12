<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Enums\Plan;

/**
 * Feature limits per plan (BYOK → seat/feature limits, not consumption). null =
 * unlimited. Centralized so enforcement and the future billing UI agree.
 */
final class PlanLimits
{
    /** @var array<string, array{members: int|null, comparison_models: int|null}> */
    private const LIMITS = [
        'free' => ['members' => 3, 'comparison_models' => 3],
        'pro' => ['members' => 10, 'comparison_models' => 5],
        'team' => ['members' => 50, 'comparison_models' => 5],
        'enterprise' => ['members' => null, 'comparison_models' => 10],
    ];

    public static function maxMembers(Plan $plan): ?int
    {
        return self::LIMITS[$plan->value]['members'] ?? null;
    }

    public static function maxComparisonModels(Plan $plan): ?int
    {
        return self::LIMITS[$plan->value]['comparison_models'] ?? null;
    }
}
