<?php

declare(strict_types=1);

namespace App\Modules\Comparison\Http\Controllers;

use App\Modules\Comparison\Actions\AddComparisonTurn;
use App\Modules\Comparison\Actions\CreateComparison;
use App\Modules\Comparison\Enums\ComparisonResultStatus;
use App\Modules\Comparison\Http\Requests\StoreComparisonRequest;
use App\Modules\Comparison\Http\Resources\ComparisonResource;
use App\Modules\Comparison\Jobs\JudgeComparisonRunJob;
use App\Modules\Comparison\Models\Comparison;
use App\Modules\Comparison\Support\JudgeModelResolver;
use App\Support\MessageAttachments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;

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
            ->with([
                'runs.results.model.provider', 'runs.results.judgeResult',
                'latestRun.results.model.provider', 'latestRun.results.judgeResult',
            ])
            ->findOrFail($comparison);

        return ComparisonResource::make($model);
    }

    /** Send a follow-up turn — fans the message out to all models with their threads. */
    public function message(Request $request, string $comparison, AddComparisonTurn $action): JsonResponse
    {
        $request->validate([
            'message' => ['nullable', 'string', 'max:50000', 'required_without:attachments'],
            ...MessageAttachments::rules(),
        ]);

        $model = Comparison::where('created_by', $request->user()->id)->findOrFail($comparison);
        $action->execute(
            $request->user(),
            $model,
            (string) $request->string('message'),
            MessageAttachments::normalize($request->input('attachments')),
        );

        return response()->json(['channel' => "comparison.{$model->id}", 'message' => 'Turn started.'], 202);
    }

    /** Judge the latest run + generate consensus (Phase 3). */
    public function judge(Request $request, string $comparison, JudgeModelResolver $resolver): JsonResponse
    {
        $request->validate(['judge_model_id' => ['nullable', 'uuid', 'exists:models,id']]);

        $model = Comparison::where('created_by', $request->user()->id)
            ->with('latestRun')
            ->findOrFail($comparison);

        $run = $model->latestRun;
        $completed = $run
            ? $run->results()->where('status', ComparisonResultStatus::Completed->value)->count()
            : 0;

        if ($completed < 2) {
            throw ValidationException::withMessages([
                'run' => 'At least two completed results are required to judge.',
            ]);
        }

        // Resolve now to fail fast (422) on a missing judge key/model.
        $judge = $resolver->resolve($request->user(), $request->input('judge_model_id'));

        JudgeComparisonRunJob::dispatch($model->organization_id, $request->user()->id, $run->id, $judge->model->id)
            ->onQueue('comparison');

        return response()->json(['channel' => "comparison.{$model->id}", 'message' => 'Judging started.'], 202);
    }
}
