<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Models\AuditLog;
use App\Modules\Organization\Http\Resources\AuditLogResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController
{
    /** Org audit trail (newest first), filterable by action + date range. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $logs = AuditLog::query()
            ->with('user')
            ->when($request->filled('action'), fn (Builder $q) => $q->where('action', $request->string('action')))
            ->when($request->filled('from'), fn (Builder $q) => $q->where('created_at', '>=', $request->string('from')))
            ->when($request->filled('to'), fn (Builder $q) => $q->where('created_at', '<=', $request->string('to')))
            ->latest('created_at')
            ->paginate(50);

        return AuditLogResource::collection($logs);
    }
}
