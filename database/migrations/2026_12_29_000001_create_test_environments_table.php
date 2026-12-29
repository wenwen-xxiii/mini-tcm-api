<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_environments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('target_url', 500);
            $table->string('e2e_test_user_email', 255)->nullable();
            $table->text('e2e_test_user_password')->nullable();
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_environments');
    }
};
