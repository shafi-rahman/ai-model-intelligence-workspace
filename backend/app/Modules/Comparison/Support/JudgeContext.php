<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Support;

use App\Modules\Provider\Contracts\ProviderContext;
use App\Modules\Provider\Contracts\ProviderDriver;
use App\Modules\Provider\Models\AiModel;

/** The resolved judge: which model judges, and how to call it (with the BYOK key). */
final readonly class JudgeContext
{
    public function __construct(
        public AiModel $model,
        public ProviderDriver $driver,
        public ProviderContext $providerContext,
    ) {}
}
