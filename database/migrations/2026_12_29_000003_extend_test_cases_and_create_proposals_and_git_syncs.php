<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->longText('playwright_script')->nullable()->after('expected_result');
            $table->string('spec_file_path')->nullable()->after('playwright_script');
            $table->foreignId('source_doc_id')->nullable()->after('spec_file_path')->constrained('component_docs')->nullOnDelete();
            $table->json('embedding_json')->nullable()->after('source_doc_id');
            $table->foreignId('approved_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('rejection_reason')->nullable()->after('approved_at');
            $table->unsignedInteger('version')->default(1)->after('rejection_reason');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE test_cases DROP CONSTRAINT IF EXISTS test_cases_status_check');
            DB::statement("ALTER TABLE test_cases ADD CONSTRAINT test_cases_status_check CHECK (status IN ('draft', 'pending_review', 'approved', 'rejected', 'outdated'))");

            $installed = DB::select("SELECT 1 FROM pg_extension WHERE extname = 'vector'");
            if (count($installed) > 0) {
                DB::statement('ALTER TABLE test_cases ADD COLUMN IF NOT EXISTS embedding vector(768)');
            }
        }

        Schema::create('test_case_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_doc_id')->constrained('component_docs')->cascadeOnDelete();
            $table->foreignId('target_test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->string('ai_provider', 32)->default('gemini');
            $table->string('ai_model', 64)->default('gemini-2.0-flash');
            $table->string('proposed_title');
            $table->json('proposed_steps');
            $table->text('proposed_expected_result');
            $table->longText('proposed_script');
            $table->string('status', 20)->default('pending_review');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['status', 'component_id', 'created_at']);
        });

        Schema::create('git_sync_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('test_case_proposals')->nullOnDelete();
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->string('repo_name')->default('sc-frontend-e2e');
            $table->string('branch_name');
            $table->string('commit_sha', 40)->nullable();
            $table->unsignedInteger('pr_number')->nullable();
            $table->string('pr_url')->nullable();
            $table->string('status', 20)->default('queued');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['component_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('git_sync_records');
        Schema::dropIfExists('test_case_proposals');

        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_doc_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'playwright_script',
                'spec_file_path',
                'embedding_json',
                'approved_at',
                'rejection_reason',
                'version',
            ]);
        });
    }
};
