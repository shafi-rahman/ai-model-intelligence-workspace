<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Support;

use App\Models\User;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Validation\ValidationException;

/**
 * Resolves the judge model (Spec 03 §2): explicit choice → org setting → a strong
 * default among the models the user holds an active key for. Builds the JudgeContext
 * with that key. Judge calls run at temperature 0 (handled by the action).
 */
final class JudgeModelResolver
{
    /** Preference order for the default judge — strongest neutral models first. */
    private const PREFERENCE = ['opus', 'gpt-4', 'sonnet', 'gpt-5', 'large'];

    public function __construct(private readonly ProviderDriverFactory $factory) {}

    public function resolve(User $user, ?string $judgeModelId): JudgeContext
    {
        $modelId = $judgeModelId
            ?? ($user->currentOrganization?->settings['judge_model_id'] ?? null)
            ?? $this->defaultModelId($user);

        if ($modelId === null) {
            throw ValidationException::withMessages([
                'judge_model_id' => 'No judge model available — add a provider key and sync models first.',
            ]);
        }

        $model = AiModel::with('provider')->findOrFail($modelId);

        $key = $user->providerKeys()
            ->where('provider_id', $model->provider_id)
            ->where('status', ProviderKeyStatus::Active)
            ->first();

        if (! $key) {
            throw ValidationException::withMessages([
                'judge_model_id' => 'You have no active API key for the judge model\'s provider.',
            ]);
        }

        return new JudgeContext(
            $model,
            $this->factory->for($model->provider),
            $this->factory->contextFor($model->provider, $key->encrypted_key),
        );
    }

    /** Pick a strong default among models the user can actually call. */
    private function defaultModelId(User $user): ?string
    {
        $providerIds = $user->providerKeys()
            ->where('status', ProviderKeyStatus::Active)
            ->pluck('provider_id');

        $candidates = AiModel::whereIn('provider_id', $providerIds)->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        foreach (self::PREFERENCE as $needle) {
            $match = $candidates->first(fn (AiModel $m) => str_contains(strtolower($m->model_key), $needle));
            if ($match) {
                return $match->id;
            }
        }

        return $candidates->first()->id;
    }
}
