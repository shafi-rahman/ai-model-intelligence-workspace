<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: cost_logs. unit_prices captures point-in-time pricing
// so historical cost stays correct when the pricing table changes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('usage_log_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->jsonb('unit_prices');           // {input, output} prices used
            $table->decimal('cost', 14, 6);
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_logs');
    }
};
