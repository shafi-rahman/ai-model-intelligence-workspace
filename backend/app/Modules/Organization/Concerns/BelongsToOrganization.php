<?php

declare(strict_types=1);

namespace App\Modules\Organization\Concerns;

use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Row-level multi-tenancy (Spec 01). Adds a global scope filtering by the active
 * org and auto-fills organization_id on create. Apply to every tenant-owned model
 * that carries an organization_id column.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        $context = app(TenantContext::class);

        static::addGlobalScope('organization', function (Builder $builder) use ($context): void {
            if ($context->has()) {
                $builder->where($builder->getModel()->getTable().'.organization_id', $context->id());
            }
        });

        static::creating(function ($model) use ($context): void {
            if ($context->has() && empty($model->organization_id)) {
                $model->organization_id = $context->id();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
