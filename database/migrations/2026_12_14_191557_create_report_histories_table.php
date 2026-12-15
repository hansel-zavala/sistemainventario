<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('report_preferences')->nullable();
        });
        Schema::create('report_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author');
            $table->string('report_type', 100);
            $table->string('format', 10);
            $table->json('filters');
            $table->json('options');
            $table->json('permissions');
            $table->unsignedBigInteger('record_count')->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 16)->default('pendiente');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'id']);
            $table->index(['report_type', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_histories');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('report_preferences');
        });
    }
};
