<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Resources;

use App\Modules\Provider\Models\AiModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiModel */
class AiModelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'model_key' => $this->model_key,
            'name' => $this->name,
            'context_window' => $this->context_window,
            'input_price' => $this->input_price,
            'output_price' => $this->output_price,
            'supports_vision' => $this->supports_vision,
            'supports_function_calling' => $this->supports_function_calling,
            'provider' => new ProviderResource($this->whenLoaded('provider')),
        ];
    }
}
