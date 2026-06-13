<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Actions;

use App\Models\User;
use App\Modules\Comparison\Models\Comparison;

/**
 * Creates a comparison + its first conversation turn (the initial prompt).
 */
final class CreateComparison
{
    public function __construct(private readonly AddComparisonTurn $addTurn) {}

    /**
     * @param  array{prompt: string, model_ids: array<int, string>, title?: string|null, project_id?: string|null}  $data
     */
    public function execute(User $user, array $data): Comparison
    {
        $comparison = Comparison::create([
            'created_by' => $user->id,
            'title' => $data['title'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'prompt' => $data['prompt'],
            'model_ids' => array_values($data['model_ids']),
        ]);

        $this->addTurn->execute($user, $comparison, $data['prompt']);

        return $comparison->load('latestRun.results.model.provider');
    }
}
