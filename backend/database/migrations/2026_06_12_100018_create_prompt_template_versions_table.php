<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: prompt_template_versions (immutable version history).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_template_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('prompt_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->text('body');
            $table->jsonb('variables')->nullable();
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestamps();

            $table->unique(['prompt_template_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prompt_template_versions');
    }
};
