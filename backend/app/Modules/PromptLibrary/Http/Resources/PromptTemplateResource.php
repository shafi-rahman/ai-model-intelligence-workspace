<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Http\Resources;

use App\Modules\PromptLibrary\Models\PromptTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PromptTemplate */
class PromptTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'visibility' => $this->visibility->value,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'current_version' => $this->whenLoaded('currentVersion', fn () => $this->currentVersion
                ? new PromptTemplateVersionResource($this->currentVersion) : null),
            'versions' => PromptTemplateVersionResource::collection($this->whenLoaded('versions')),
        ];
    }
}
