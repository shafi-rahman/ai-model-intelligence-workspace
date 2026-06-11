<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: comparison_runs (one execution of a comparison).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comparison_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('comparison_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['queued', 'running', 'partial', 'completed', 'failed'])->default('queued');
            // Set by the judge (Phase 3). No FK — results are created after the run.
            $table->uuid('winner_result_id')->nullable();
            $table->jsonb('consensus')->nullable(); // combined answer, shared insights, missing info
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comparison_runs');
    }
};
