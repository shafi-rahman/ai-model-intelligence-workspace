<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: models (discovered per provider).
// Pricing is sourced from a maintained seed (providers rarely return it); historical
// cost uses point-in-time prices stored on cost_logs.unit_prices.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('provider_id')->constrained()->cascadeOnDelete();
            $table->string('model_key');                // provider's model id
            $table->string('name');
            $table->integer('context_window')->nullable();
            $table->decimal('input_price', 14, 6)->nullable();  // per 1K tokens, USD
            $table->decimal('output_price', 14, 6)->nullable(); // per 1K tokens, USD
            $table->boolean('supports_vision')->default(false);
            $table->boolean('supports_images')->default(false);
            $table->boolean('supports_reasoning')->default(false);
            $table->boolean('supports_function_calling')->default(false);
            $table->jsonb('metadata')->nullable();      // raw discovery payload
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider_id', 'model_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('models');
    }
};
