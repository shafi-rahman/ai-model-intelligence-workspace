<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Support\BillingService;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;

class BillingController
{
    public function __construct(private readonly BillingService $billing) {}

    /** Current plan + subscription state for the active org. */
    public function status(Request $request): JsonResponse
    {
        $org = $this->org($request)->load('subscription');

        return response()->json([
            'configured' => $this->billing->configured(),
            'plan' => $org->plan->value,
            'subscription' => $org->subscription ? [
                'plan' => $org->subscription->plan->value,
                'status' => $org->subscription->status,
                'active' => $org->subscription->active(),
                'seats' => $org->subscription->seats,
                'ends_at' => $org->subscription->ends_at,
            ] : null,
            'available_plans' => collect(['pro', 'team', 'enterprise'])
                ->map(fn ($p) => ['plan' => $p, 'priced' => $this->billing->priceFor($p) !== null])
                ->all(),
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $request->validate(['plan' => ['required', 'in:pro,team,enterprise']]);

        if (! $this->billing->configured()) {
            return response()->json(['message' => 'Billing is not configured.'], 503);
        }

        $url = $this->billing->checkoutUrl(
            $this->org($request),
            (string) $request->string('plan'),
            (string) ($request->input('success_url') ?: 'http://localhost:8301/reports?checkout=success'),
            (string) ($request->input('cancel_url') ?: 'http://localhost:8301/reports?checkout=cancel'),
        );

        return response()->json(['url' => $url]);
    }

    public function portal(Request $request): JsonResponse
    {
        if (! $this->billing->configured()) {
            return response()->json(['message' => 'Billing is not configured.'], 503);
        }

        $url = $this->billing->portalUrl(
            $this->org($request),
            (string) ($request->input('return_url') ?: 'http://localhost:8301/reports'),
        );

        return response()->json(['url' => $url]);
    }

    /** Public Stripe webhook (signature-verified). */
    public function webhook(Request $request): JsonResponse
    {
        try {
            $event = $this->billing->verifyWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (SignatureVerificationException|\UnexpectedValueException $e) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        try {
            $this->billing->applyEvent($event);
        } catch (\Throwable $e) {
            // 500 so Stripe retries (a swallowed 200 would silently drop the event).
            Log::error('Stripe webhook handling failed: '.$e->getMessage());

            return response()->json(['message' => 'Webhook handling failed.'], 500);
        }

        return response()->json(['received' => true]);
    }

    private function org(Request $request): Organization
    {
        return Organization::findOrFail($request->user()->current_organization_id);
    }
}
