<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Resources;

use App\Modules\Chat\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Message */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'chat_id' => $this->chat_id,
            'role' => $this->role,
            'content' => $this->content,
            // Lightweight metadata only — the file bodies (text/url) stay server-side.
            'attachments' => collect($this->attachments ?? [])
                ->map(fn (array $a): array => [
                    'name' => $a['name'] ?? 'file',
                    'kind' => $a['kind'] ?? 'text',
                    'mime' => $a['mime'] ?? null,
                ])
                ->all() ?: null,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'latency_ms' => $this->latency_ms,
            'created_at' => $this->created_at,
        ];
    }
}
