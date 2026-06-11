<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Controllers;

use App\Modules\Comparison\Actions\CreateComparison;
use App\Modules\Comparison\Http\Requests\StoreComparisonRequest;
use App\Modules\Comparison\Http\Resources\ComparisonResource;
use App\Modules\Comparison\Models\Comparison;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ComparisonController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $comparisons = Comparison::where('created_by', $request->user()->id)
            ->with('latestRun')
            ->latest()
            ->get();

        return ComparisonResource::collection($comparisons);
    }

    public function store(StoreComparisonRequest $request, CreateComparison $action): JsonResource
    {
        $comparison = $action->execute($request->user(), $request->validated());

        return ComparisonResource::make($comparison);
    }

    public function show(Request $request, string $comparison): JsonResource
    {
        $model = Comparison::where('created_by', $request->user()->id)
            ->with('latestRun.results.model.provider')
            ->findOrFail($comparison);

        return ComparisonResource::make($model);
    }
}
