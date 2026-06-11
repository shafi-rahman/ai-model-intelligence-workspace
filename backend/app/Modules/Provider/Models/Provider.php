<?php

declare(strict_types=1);

namespace App\Modules\Provider\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Global provider catalog (NOT tenant-owned). Seeded, e.g. openai/anthropic/ollama.
 */
class Provider extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'name', 'base_url', 'capabilities', 'enabled'];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'enabled' => 'boolean',
        ];
    }

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class);
    }

    public function keys(): HasMany
    {
        return $this->hasMany(ProviderKey::class);
    }
}
