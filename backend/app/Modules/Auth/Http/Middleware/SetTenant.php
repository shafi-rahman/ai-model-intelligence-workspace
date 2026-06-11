<?php

declare(strict_types=1);

namespace App\Modules\Auth\Http\Middleware;

use App\Modules\Organization\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active organization for an authenticated request and binds it into
 * TenantContext, which drives the BelongsToOrganization global scope. Runs after
 * auth:sanctum. Verifies the user actually belongs to their current org.
 */
class SetTenant
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $organizationId = $user?->current_organization_id;

        if (! $organizationId) {
            return response()->json(['message' => 'No active organization selected.'], 409);
        }

        // Membership check — never trust current_organization_id blindly.
        if (! $user->organizations()->whereKey($organizationId)->exists()) {
            return response()->json(['message' => 'You do not belong to the active organization.'], 403);
        }

        $this->tenant->set($organizationId);

        try {
            return $next($request);
        } finally {
            $this->tenant->forget();
        }
    }
}
