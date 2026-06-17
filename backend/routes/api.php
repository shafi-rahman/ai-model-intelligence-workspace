<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Benchmark\Http\Controllers\BenchmarkController;
use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Chat\Http\Controllers\ChatController;
use App\Modules\Chat\Http\Controllers\ChatMessageController;
use App\Modules\Comparison\Http\Controllers\ComparisonController;
use App\Modules\Organization\Http\Controllers\AuditLogController;
use App\Modules\Organization\Http\Controllers\OrganizationMemberController;
use App\Modules\PromptLibrary\Http\Controllers\PromptTemplateController;
use App\Modules\Provider\Http\Controllers\ModelController;
use App\Modules\Provider\Http\Controllers\ProviderController;
use App\Modules\Provider\Http\Controllers\ProviderKeyController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public auth endpoints (throttled to blunt brute-force / signup spam).
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    // Public Stripe webhook (signature-verified, no auth/tenant).
    Route::post('billing/webhook', [BillingController::class, 'webhook']);

    // Authenticated endpoints (coarse per-user rate limit as defence-in-depth).
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);

        // Global provider catalog (not tenant-specific).
        Route::get('providers', [ProviderController::class, 'index']);

        // Tenant-scoped endpoints (TenantContext set from the current organization).
        Route::middleware('tenant')->group(function () {
            // BYOK keys are per-user (owner_user_id) — each member manages their own,
            // so no org-admin gate; isolation is enforced by ownership scoping.
            Route::get('provider-keys', [ProviderKeyController::class, 'index']);
            Route::post('provider-keys', [ProviderKeyController::class, 'store']);
            Route::delete('provider-keys/{providerKey}', [ProviderKeyController::class, 'destroy']);
            Route::post('provider-keys/{providerKey}/test', [ProviderKeyController::class, 'test'])->middleware('throttle:llm');
            Route::post('provider-keys/{providerKey}/sync-models', [ProviderKeyController::class, 'syncModels'])->middleware('throttle:llm');

            Route::get('models', [ModelController::class, 'index']);
            Route::get('model-selection', [ModelController::class, 'selection']);
            Route::put('model-selection', [ModelController::class, 'updateSelection'])->middleware('permission:manage_providers');
            Route::post('models/{model}/test', [ModelController::class, 'test'])->middleware('throttle:llm');

            // Organization members & RBAC.
            Route::get('organization/members', [OrganizationMemberController::class, 'index']);
            Route::middleware('permission:manage_team')->group(function () {
                Route::post('organization/members', [OrganizationMemberController::class, 'store']);
                Route::patch('organization/members/{user}', [OrganizationMemberController::class, 'updateRole']);
                Route::delete('organization/members/{user}', [OrganizationMemberController::class, 'destroy']);
            });

            // Audit trail (owner/admin).
            Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:manage_team');

            // Billing (owner-only).
            Route::middleware('permission:manage_billing')->group(function () {
                Route::get('billing', [BillingController::class, 'status']);
                Route::post('billing/checkout', [BillingController::class, 'checkout']);
                Route::post('billing/portal', [BillingController::class, 'portal']);
            });

            // Chat workspace.
            Route::get('chats', [ChatController::class, 'index']);
            Route::post('chats', [ChatController::class, 'store']);
            Route::get('chats/{chat}', [ChatController::class, 'show']);
            Route::patch('chats/{chat}', [ChatController::class, 'update']);
            Route::post('chats/{chat}/messages', [ChatMessageController::class, 'store'])->middleware('throttle:llm');
            Route::post('chats/{chat}/messages/stream', [ChatMessageController::class, 'stream'])->middleware('throttle:llm');

            // Multi-model comparison.
            Route::get('comparisons', [ComparisonController::class, 'index']);
            Route::post('comparisons', [ComparisonController::class, 'store'])->middleware('throttle:llm');
            Route::get('comparisons/{comparison}', [ComparisonController::class, 'show']);
            Route::post('comparisons/{comparison}/messages', [ComparisonController::class, 'message'])->middleware('throttle:llm');
            Route::post('comparisons/{comparison}/judge', [ComparisonController::class, 'judge'])->middleware('throttle:llm');

            // Prompt Library.
            Route::get('prompt-templates', [PromptTemplateController::class, 'index']);
            Route::post('prompt-templates', [PromptTemplateController::class, 'store']);
            Route::get('prompt-templates/{promptTemplate}', [PromptTemplateController::class, 'show']);
            Route::patch('prompt-templates/{promptTemplate}', [PromptTemplateController::class, 'update']);
            Route::delete('prompt-templates/{promptTemplate}', [PromptTemplateController::class, 'destroy']);
            Route::post('prompt-templates/{promptTemplate}/versions', [PromptTemplateController::class, 'storeVersion']);

            // Benchmarking.
            Route::get('benchmarks', [BenchmarkController::class, 'index']);
            Route::post('benchmarks', [BenchmarkController::class, 'store']);
            Route::get('benchmarks/{benchmark}', [BenchmarkController::class, 'show']);
            Route::post('benchmarks/{benchmark}/run', [BenchmarkController::class, 'run'])->middleware('throttle:llm');

            // Reporting.
            Route::get('reports/summary', [ReportController::class, 'summary']);
            Route::get('reports/usage', [ReportController::class, 'usage']);
            Route::get('reports/usage.csv', [ReportController::class, 'usageCsv'])
                ->middleware('permission:export_reports');
        });
    });
});
