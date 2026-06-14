<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reference files attached to a comparison turn (mirrors messages.attachments).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comparison_runs', function (Blueprint $table) {
            $table->jsonb('attachments')->nullable()->after('prompt');
        });
    }

    public function down(): void
    {
        Schema::table('comparison_runs', function (Blueprint $table) {
            $table->dropColumn('attachments');
        });
    }
};
