<?php

declare(strict_types=1);

namespace App\Modules\Provider\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A discovered model on a provider. Named AiModel to avoid clashing with
 * Eloquent\Model; maps to the `models` table. Global (scoped via provider).
 */
class AiModel extends Model
{
    use HasUuids;

    protected $table = 'models';

    protected $fillable = [
        'provider_id', 'model_key', 'name', 'context_window',
        'input_price', 'output_price',
        'supports_vision', 'supports_images', 'supports_reasoning', 'supports_function_calling',
        'metadata', 'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'context_window' => 'integer',
            'input_price' => 'decimal:6',
            'output_price' => 'decimal:6',
            'supports_vision' => 'boolean',
            'supports_images' => 'boolean',
            'supports_reasoning' => 'boolean',
            'supports_function_calling' => 'boolean',
            'metadata' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
