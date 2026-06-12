<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Subscription;
use App\Modules\Organization\Enums\Plan;
use App\Modules\Organization\Models\Organization;
use RuntimeException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Stripe billing for organizations (per-org, seat-based). Network calls go through
 * the Stripe SDK; applyEvent() is pure (takes a decoded event array) so webhook
 * handling is unit-testable without Stripe.
 */
final class BillingService
{
    public function configured(): bool
    {
        return ! empty(config('billing.secret'));
    }

    private function client(): StripeClient
    {
        if (! $this->configured()) {
            throw new RuntimeException('Stripe is not configured.');
        }

        return new StripeClient((string) config('billing.secret'));
    }

    public function priceFor(string $plan): ?string
    {
        return config("billing.prices.{$plan}");
    }

    public function planForPrice(?string $priceId): Plan
    {
        if ($priceId !== null) {
            foreach ((array) config('billing.prices') as $plan => $price) {
                if ($price === $priceId) {
                    return Plan::from($plan);
                }
            }
        }

        return Plan::Free;
    }

    public function ensureCustomer(Organization $org): string
    {
        if ($org->stripe_customer_id) {
            return $org->stripe_customer_id;
        }

        $customer = $this->client()->customers->create([
            'name' => $org->name,
            'metadata' => ['organization_id' => $org->id],
        ]);
        $org->update(['stripe_customer_id' => $customer->id]);

        return $customer->id;
    }

    public function checkoutUrl(Organization $org, string $plan, string $successUrl, string $cancelUrl): string
    {
        $price = $this->priceFor($plan);
        if (! $price) {
            throw new RuntimeException("No Stripe price configured for plan [{$plan}].");
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->ensureCustomer($org),
            'line_items' => [['price' => $price, 'quantity' => max(1, $org->users()->count())]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => ['organization_id' => $org->id, 'plan' => $plan],
        ]);

        return $session->url;
    }

    public function portalUrl(Organization $org, string $returnUrl): string
    {
        return $this->client()->billingPortal->sessions->create([
            'customer' => $this->ensureCustomer($org),
            'return_url' => $returnUrl,
        ])->url;
    }

    /**
     * Verify + decode a webhook payload into an event array.
     *
     * @return array<string, mixed>
     */
    public function verifyWebhook(string $payload, ?string $signature): array
    {
        $event = Webhook::constructEvent($payload, (string) $signature, (string) config('billing.webhook_secret'));

        return $event->toArray();
    }

    /**
     * Apply a Stripe subscription event to local state. Pure — no network.
     *
     * @param  array<string, mixed>  $event
     */
    public function applyEvent(array $event): void
    {
        $type = $event['type'] ?? '';
        $object = $event['data']['object'] ?? [];
        $customerId = $object['customer'] ?? null;

        if (! $customerId) {
            return;
        }

        $org = Organization::where('stripe_customer_id', $customerId)->first();
        if (! $org) {
            return;
        }

        if ($type === 'customer.subscription.deleted') {
            Subscription::where('organization_id', $org->id)
                ->update(['status' => 'canceled', 'ends_at' => now()]);
            $org->update(['plan' => Plan::Free->value]);

            return;
        }

        if (in_array($type, ['customer.subscription.created', 'customer.subscription.updated'], true)) {
            $priceId = $object['items']['data'][0]['price']['id'] ?? null;
            $plan = $this->planForPrice($priceId);
            $status = $object['status'] ?? 'active';

            Subscription::updateOrCreate(
                ['organization_id' => $org->id],
                [
                    'plan' => $plan->value,
                    'status' => $status,
                    'stripe_subscription_id' => $object['id'] ?? null,
                    'stripe_price_id' => $priceId,
                ],
            );

            if (in_array($status, ['active', 'trialing'], true)) {
                $org->update(['plan' => $plan->value]);
            }
        }
    }
}
