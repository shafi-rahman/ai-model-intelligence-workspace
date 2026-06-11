<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AMIW data model — Spec 01: messages. content is multi-part jsonb (decision #4),
// matching the Spec 02 Message DTO (text + image/file parts).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('chat_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['system', 'user', 'assistant', 'tool']);
            $table->jsonb('content');                       // [{type:text|image|file,...}]
            $table->jsonb('attachments')->nullable();       // raw file refs (S3 keys)
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->integer('latency_ms')->nullable();
            // Soft link to usage_logs (no DB FK — usage_logs is created afterward).
            $table->uuid('usage_log_id')->nullable()->index();
            $table->timestamps();

            $table->index('chat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
