<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Controllers;

use App\Modules\Provider\Http\Resources\AiModelResource;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ModelController
{
    /** Discovered models, optionally filtered by provider. Global catalog. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $models = AiModel::with('provider')
            ->when($request->filled('provider_id'), fn ($q) => $q->where('provider_id', $request->string('provider_id')))
            ->orderBy('name')
            ->get();

        return AiModelResource::collection($models);
    }
}
