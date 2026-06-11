<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Resources;

use App\Modules\Provider\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Provider */
class ProviderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'base_url' => $this->base_url,
            'capabilities' => $this->capabilities,
            'enabled' => $this->enabled,
        ];
    }
}
