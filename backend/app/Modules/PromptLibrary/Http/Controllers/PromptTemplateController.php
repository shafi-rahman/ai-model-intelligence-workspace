<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Http\Controllers;

use App\Modules\PromptLibrary\Actions\AddPromptVersion;
use App\Modules\PromptLibrary\Actions\CreatePromptTemplate;
use App\Modules\PromptLibrary\Http\Requests\AddPromptVersionRequest;
use App\Modules\PromptLibrary\Http\Requests\StorePromptTemplateRequest;
use App\Modules\PromptLibrary\Http\Requests\UpdatePromptTemplateRequest;
use App\Modules\PromptLibrary\Http\Resources\PromptTemplateResource;
use App\Modules\PromptLibrary\Models\PromptTemplate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class PromptTemplateController
{
    /** List templates visible to the user, with optional ?q and ?category filters. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $templates = PromptTemplate::query()
            ->visibleTo($request->user())
            ->when($request->filled('category'), fn (Builder $q) => $q->where('category', $request->string('category')))
            ->when($request->filled('q'), function (Builder $q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(function (Builder $inner) use ($term) {
                    $inner->where('name', 'ilike', $term)
                        ->orWhereHas('currentVersion', fn (Builder $v) => $v->where('body', 'ilike', $term));
                });
            })
            ->with('currentVersion')
            ->latest()
            ->get();

        return PromptTemplateResource::collection($templates);
    }

    public function store(StorePromptTemplateRequest $request, CreatePromptTemplate $action): JsonResource
    {
        return PromptTemplateResource::make($action->execute($request->user(), $request->validated()));
    }

    public function show(Request $request, string $promptTemplate): JsonResource
    {
        $template = PromptTemplate::query()
            ->visibleTo($request->user())
            ->with(['currentVersion', 'versions'])
            ->findOrFail($promptTemplate);

        return PromptTemplateResource::make($template);
    }

    public function update(UpdatePromptTemplateRequest $request, string $promptTemplate): JsonResource
    {
        $template = $this->ownedTemplate($request, $promptTemplate);
        $template->update($request->validated());

        return PromptTemplateResource::make($template->load('currentVersion'));
    }

    public function destroy(Request $request, string $promptTemplate): JsonResponse
    {
        $this->ownedTemplate($request, $promptTemplate)->delete();

        return response()->json(['message' => 'Prompt template deleted.']);
    }

    public function storeVersion(AddPromptVersionRequest $request, string $promptTemplate, AddPromptVersion $action): JsonResource
    {
        $template = $this->ownedTemplate($request, $promptTemplate);
        $action->execute($request->user(), $template, $request->validated());

        return PromptTemplateResource::make($template->fresh(['currentVersion', 'versions']));
    }

    /** Mutations are restricted to the creator. */
    private function ownedTemplate(Request $request, string $id): PromptTemplate
    {
        return PromptTemplate::where('created_by', $request->user()->id)->findOrFail($id);
    }
}
