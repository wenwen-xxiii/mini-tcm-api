<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_runs', function (Blueprint $table) {
            $table->string('suite_name')->nullable()->after('component_id');
            $table->json('browsers')->nullable()->after('suite_name');
            $table->string('trigger_source', 20)->default('manual')->after('browsers');
            $table->string('target_url')->nullable()->after('trigger_source');
            $table->foreignId('triggered_by')->nullable()->after('target_url')->constrained('users')->nullOnDelete();
            $table->integer('flaky_count')->default(0)->after('failed_count');
            $table->text('error_summary')->nullable()->after('flaky_count');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE test_runs ALTER COLUMN component_id DROP NOT NULL');
            DB::statement('ALTER TABLE test_runs DROP CONSTRAINT IF EXISTS test_runs_status_check');
            DB::statement("ALTER TABLE test_runs ADD CONSTRAINT test_runs_status_check CHECK (status IN ('queued', 'running', 'passed', 'failed', 'errored'))");
        }

        Schema::create('test_run_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_id')->constrained('test_runs')->cascadeOnDelete();
            $table->foreignId('test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->string('browser', 20)->default('chromium');
            $table->string('title');
            $table->string('status', 20)->default('passed');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('failed_step')->nullable();
            $table->text('error_message')->nullable();
            $table->longText('error_stack')->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamps();

            $table->index(['test_run_id', 'status']);
            $table->index(['test_case_id', 'created_at']);
        });

        Schema::create('test_artifacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_id')->constrained('test_runs')->cascadeOnDelete();
            $table->foreignId('test_run_result_id')->nullable()->constrained('test_run_results')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('storage_disk', 20)->default('local');
            $table->string('storage_key');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamps();

            $table->index(['test_run_id', 'type']);
        });

        Schema::create('jira_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_run_result_id')->constrained('test_run_results')->cascadeOnDelete();
            $table->foreignId('test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->string('jira_key', 32);
            $table->string('jira_url');
            $table->string('summary');
            $table->string('filing_mode', 16)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['test_run_result_id', 'jira_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jira_issues');
        Schema::dropIfExists('test_artifacts');
        Schema::dropIfExists('test_run_results');

        Schema::table('test_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('triggered_by');
            $table->dropColumn([
                'suite_name',
                'browsers',
                'trigger_source',
                'target_url',
                'flaky_count',
                'error_summary',
            ]);
        });
    }
};
