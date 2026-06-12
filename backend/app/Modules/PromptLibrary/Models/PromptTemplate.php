<?php

declare(strict_types=1);

namespace App\Modules\PromptLibrary\Models;

use App\Models\User;
use App\Modules\Organization\Concerns\BelongsToOrganization;
use App\Modules\PromptLibrary\Enums\PromptVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PromptTemplate extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'created_by', 'name', 'category', 'visibility', 'current_version_id'];

    protected function casts(): array
    {
        return ['visibility' => PromptVisibility::class];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PromptTemplateVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(PromptTemplateVersion::class, 'current_version_id');
    }

    /** Templates the user may see: their own + org-wide (team handled in Phase 5). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('created_by', $user->id)
                ->orWhere('visibility', PromptVisibility::Organization->value);
        });
    }
}
