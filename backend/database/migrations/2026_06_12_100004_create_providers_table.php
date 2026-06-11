<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: providers (global seeded catalog, NOT tenant-owned).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->unique();            // openai, anthropic, ollama…
            $table->string('name');
            $table->string('base_url')->nullable();     // overridable (e.g. self-hosted Ollama)
            $table->jsonb('capabilities')->nullable();  // declared method support (Spec 02)
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('providers');
    }
};
