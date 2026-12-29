<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('component_docs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('markdown_content');
            $table->json('frontmatter');
            $table->string('content_hash', 64);
            $table->json('embedding_json')->nullable();
            $table->string('generation_status', 20)->default('pending');
            $table->text('generation_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['component_id', 'version']);
            $table->index(['component_id', 'created_at']);
            $table->index('generation_status');
        });

        Schema::table('components', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
            $table->foreignId('current_doc_id')->nullable()->after('description')->constrained('component_docs')->nullOnDelete();
            $table->boolean('auto_file_jira')->default(false)->after('current_doc_id');
            $table->foreignId('created_by')->nullable()->after('auto_file_jira')->constrained('users')->nullOnDelete();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            $installed = DB::select("SELECT 1 FROM pg_extension WHERE extname = 'vector'");
            if (count($installed) > 0) {
                DB::statement('ALTER TABLE component_docs ADD COLUMN IF NOT EXISTS embedding vector(768)');
            }
        }
    }

    public function down(): void
    {
        Schema::table('components', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_doc_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['slug', 'auto_file_jira']);
        });

        Schema::dropIfExists('component_docs');
    }
};
