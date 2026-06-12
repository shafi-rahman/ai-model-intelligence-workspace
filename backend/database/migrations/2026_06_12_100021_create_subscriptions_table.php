<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: per-organization billing (Stripe). One subscription
// row per org; plan also mirrored on organizations.plan for fast gating.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('stripe_customer_id')->nullable()->after('plan');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('plan', ['free', 'pro', 'team', 'enterprise'])->default('free');
            $table->string('status')->nullable();         // active, trialing, past_due, canceled…
            $table->string('stripe_subscription_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->unsignedInteger('seats')->default(1);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('stripe_customer_id');
        });
    }
};
