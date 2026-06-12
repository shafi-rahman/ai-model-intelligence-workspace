<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Http\Resources;

use App\Modules\PromptLibrary\Models\PromptTemplateVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PromptTemplateVersion */
class PromptTemplateVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'body' => $this->body,
            'variables' => $this->variables,
            'created_at' => $this->created_at,
        ];
    }
}
