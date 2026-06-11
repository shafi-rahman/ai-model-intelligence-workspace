<?php

declare(strict_types=1);

namespace App\Modules\Chat\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Scoped to a tenant via its chat (no own organization_id). `content` is the
 * multi-part jsonb array matching the Spec 02 Message DTO.
 */
class Message extends Model
{
    use HasUuids;

    protected $fillable = [
        'chat_id', 'role', 'content', 'attachments',
        'input_tokens', 'output_tokens', 'latency_ms', 'usage_log_id',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'attachments' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
        ];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }
}
