<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Each run becomes a conversation turn with its own prompt (multi-turn comparison).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comparison_runs', function (Blueprint $table) {
            $table->text('prompt')->nullable()->after('comparison_id');
        });

        // Backfill existing single-turn runs from their comparison's prompt.
        DB::statement('UPDATE comparison_runs cr SET prompt = c.prompt FROM comparisons c WHERE c.id = cr.comparison_id AND cr.prompt IS NULL');
    }

    public function down(): void
    {
        Schema::table('comparison_runs', function (Blueprint $table) {
            $table->dropColumn('prompt');
        });
    }
};
