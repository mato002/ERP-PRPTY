<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('format', 12);
            $table->json('filters')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->string('disk', 30)->default('local');
            $table->string('path')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            // Export workers populate this when they enqueue a file. Keep the
            // schema migration valid on MySQL, which rejects a NOT NULL
            // timestamp without a default on strict installations.
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('report_export_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_export_id')->nullable()->constrained('report_exports')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('ip_address', 45)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_export_audits');
        Schema::dropIfExists('report_exports');
    }
};
