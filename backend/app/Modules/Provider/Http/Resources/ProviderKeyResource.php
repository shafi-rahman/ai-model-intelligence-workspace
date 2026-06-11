<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Resources;

use App\Modules\Provider\Models\ProviderKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never exposes the secret — only the last four characters.
 *
 * @mixin ProviderKey
 */
class ProviderKeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'last_four' => $this->last_four,
            'status' => $this->status->value,
            'last_validated_at' => $this->last_validated_at,
            'created_at' => $this->created_at,
            'provider' => new ProviderResource($this->whenLoaded('provider')),
        ];
    }
}
