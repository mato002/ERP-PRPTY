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
            $table->timestamp('expires_at')->index();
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
