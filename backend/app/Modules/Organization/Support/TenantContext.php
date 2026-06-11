<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

/**
 * Holds the active organization id for the current request/job. Bound as a
 * singleton (see AppServiceProvider) and set by tenancy middleware after auth.
 *
 * The BelongsToOrganization global scope reads this at query-build time, so when
 * no tenant is set (console, system jobs) queries are NOT scoped — callers in
 * those contexts must scope explicitly.
 */
final class TenantContext
{
    private ?string $organizationId = null;

    public function set(?string $organizationId): void
    {
        $this->organizationId = $organizationId;
    }

    public function id(): ?string
    {
        return $this->organizationId;
    }

    public function has(): bool
    {
        return $this->organizationId !== null;
    }

    public function forget(): void
    {
        $this->organizationId = null;
    }
}
