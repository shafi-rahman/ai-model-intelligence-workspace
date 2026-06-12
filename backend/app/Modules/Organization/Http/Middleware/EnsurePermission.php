<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Middleware;

use App\Modules\Organization\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authorizes the acting user's role in the active org against a required permission.
 * Runs after auth + tenant. Usage: ->middleware('permission:manage_team').
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $required = Permission::from($permission);

        if (! $request->user()?->hasPermissionInCurrentOrg($required)) {
            return response()->json([
                'message' => "Your role lacks the required permission: {$permission}.",
            ], 403);
        }

        return $next($request);
    }
}
