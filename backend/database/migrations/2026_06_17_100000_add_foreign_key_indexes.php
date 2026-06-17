<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Postgres does NOT auto-create indexes on foreign-key columns. These back the
 * cascade hot paths, tenant-scoped queries (organization_id), and Reporting joins.
 * Idempotent (CREATE INDEX IF NOT EXISTS) so it's safe to re-run.
 *
 * For very large existing tables, prefer running CREATE INDEX CONCURRENTLY by hand
 * (see PRODUCTION.md) — these tables are small at this stage, so plain creates are fine.
 */
return new class extends Migration
{
    /** @var array<string, array<int, string>> */
    private array $indexes = [
        'comparison_runs' => ['comparison_id', 'winner_result_id'],
        'comparison_results' => ['comparison_run_id', 'model_id'],
        'judge_results' => ['comparison_result_id', 'judge_model_id'],
        'benchmark_runs' => ['benchmark_id'],
        'usage_logs' => ['user_id', 'provider_id', 'model_id', 'organization_id'],
        'cost_logs' => ['usage_log_id', 'organization_id'],
        'organization_user' => ['user_id', 'invited_by'],
        'chats' => ['project_id', 'created_by', 'model_id', 'organization_id'],
        'comparisons' => ['project_id', 'created_by', 'organization_id'],
        'audit_logs' => ['user_id', 'organization_id'],
        'prompt_templates' => ['created_by', 'organization_id'],
        'prompt_template_versions' => ['prompt_template_id', 'created_by'],
        'benchmarks' => ['created_by', 'organization_id'],
        'provider_keys' => ['provider_id', 'owner_user_id'],
        'projects' => ['team_id', 'created_by'],
        'organizations' => ['owner_id'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $name = "idx_{$table}_{$column}";
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$column})");
            }
        }

        // Polymorphic usage lookups (UsageRecorder writes source_type/source_id).
        if (Schema::hasTable('usage_logs') && Schema::hasColumn('usage_logs', 'source_id')) {
            DB::statement('CREATE INDEX IF NOT EXISTS idx_usage_logs_source ON usage_logs (source_type, source_id)');
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement("DROP INDEX IF EXISTS idx_{$table}_{$column}");
            }
        }
        DB::statement('DROP INDEX IF EXISTS idx_usage_logs_source');
    }
};
