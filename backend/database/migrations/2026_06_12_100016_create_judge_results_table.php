<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01/03: judge_results (one score row per result).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('judge_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('comparison_result_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('judge_model_id')->constrained('models');
            $table->string('rubric_version'); // reproducibility (Spec 03 §5)
            // 0–100 per metric.
            $table->unsignedTinyInteger('accuracy');
            $table->unsignedTinyInteger('completeness');
            $table->unsignedTinyInteger('structure');
            $table->unsignedTinyInteger('creativity');
            $table->unsignedTinyInteger('reasoning');
            $table->unsignedTinyInteger('overall'); // weighted aggregate
            $table->text('rationale');
            // Bias flag: candidate judged by its own model family (Spec 03 §2).
            $table->boolean('self_judged')->default(false);
            $table->timestamps();

            $table->unique(['comparison_result_id', 'judge_model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('judge_results');
    }
};
