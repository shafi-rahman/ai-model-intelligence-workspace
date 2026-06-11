<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: comparison_results (one per model in a run).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comparison_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('comparison_run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('model_id')->constrained('models');
            $table->enum('status', ['pending', 'streaming', 'completed', 'error'])->default('pending');
            $table->text('response')->nullable();
            $table->jsonb('error')->nullable(); // normalized error (Spec 02)
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->integer('latency_ms')->nullable();
            $table->decimal('cost', 14, 6)->nullable();
            $table->timestamps();

            $table->index('comparison_run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comparison_results');
    }
};
