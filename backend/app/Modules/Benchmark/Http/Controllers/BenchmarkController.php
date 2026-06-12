<?php

declare(strict_types=1);

namespace App\Modules\Benchmark\Http\Controllers;

use App\Modules\Benchmark\Actions\CreateBenchmark;
use App\Modules\Benchmark\Enums\BenchmarkRunStatus;
use App\Modules\Benchmark\Http\Requests\StoreBenchmarkRequest;
use App\Modules\Benchmark\Http\Resources\BenchmarkResource;
use App\Modules\Benchmark\Jobs\RunBenchmarkJob;
use App\Modules\Benchmark\Models\Benchmark;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class BenchmarkController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return BenchmarkResource::collection(
            Benchmark::where('created_by', $request->user()->id)->latest()->get()
        );
    }

    public function store(StoreBenchmarkRequest $request, CreateBenchmark $action): JsonResource
    {
        return BenchmarkResource::make($action->execute($request->user(), $request->validated()));
    }

    public function show(Request $request, string $benchmark): JsonResource
    {
        return BenchmarkResource::make($this->owned($request, $benchmark)->load('runs'));
    }

    /** Queue a new run of the benchmark. */
    public function run(Request $request, string $benchmark): JsonResponse
    {
        $model = $this->owned($request, $benchmark);
        $run = $model->runs()->create(['status' => BenchmarkRunStatus::Queued]);

        RunBenchmarkJob::dispatch($model->organization_id, $request->user()->id, $model->id, $run->id)
            ->onQueue('benchmark');

        return response()->json(['run_id' => $run->id, 'message' => 'Benchmark run started.'], 202);
    }

    private function owned(Request $request, string $id): Benchmark
    {
        return Benchmark::where('created_by', $request->user()->id)->findOrFail($id);
    }
}
