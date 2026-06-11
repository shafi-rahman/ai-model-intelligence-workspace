<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: provider_keys (BYOK, encrypted, strictly per-user).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('provider_id')->constrained();
            // Decision #2: keys are strictly per-user — owner_user_id NOT NULL.
            $table->foreignUuid('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('label');
            $table->text('encrypted_key');              // AES-256 via Laravel encrypted cast
            $table->string('last_four', 4);             // display only
            $table->enum('status', ['active', 'invalid', 'revoked'])->default('active');
            $table->timestamp('last_validated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'provider_id']);
            $table->index('owner_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_keys');
    }
};
