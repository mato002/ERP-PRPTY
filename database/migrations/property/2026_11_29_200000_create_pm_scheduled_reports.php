<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_scheduled_reports')) return;

        Schema::create('pm_scheduled_reports', function (Blueprint $table): void {
            $table->id();
            MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
            MigrationForeignKey::constrain($table, 'agent_user_id', 'users', 'pm_scheduled_agent_fk');
            MigrationForeignKey::idColumn($table, 'user_id', 'users');
            MigrationForeignKey::constrain($table, 'user_id', 'users', 'pm_scheduled_user_fk');
            MigrationForeignKey::idColumn($table, 'saved_report_id', 'pm_saved_report_definitions');
            MigrationForeignKey::constrain($table, 'saved_report_id', 'pm_saved_report_definitions', 'pm_scheduled_report_fk');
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
