<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_scheduled_reports')) return;

        Schema::create('pm_scheduled_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('saved_report_id')->constrained('pm_saved_report_definitions')->cascadeOnDelete();
            $table->string('frequency', 16);
            $table->string('recipient_email', 190);
            $table->boolean('active')->default(true);
            $table->timestamp('next_run_at')->index();
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_status', 20)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['agent_user_id', 'saved_report_id', 'user_id'], 'pm_scheduled_reports_identity_unique');
            $table->index(['active', 'next_run_at'], 'pm_scheduled_reports_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_scheduled_reports');
    }
};
