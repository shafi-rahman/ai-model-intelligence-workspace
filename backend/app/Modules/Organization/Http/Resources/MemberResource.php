<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->pivot->role,
            'joined_at' => $this->pivot->joined_at,
            'is_owner' => $this->pivot->role === 'owner',
        ];
    }
}
