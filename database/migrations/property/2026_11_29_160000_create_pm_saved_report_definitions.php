<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_saved_report_definitions')) {
            Schema::create('pm_saved_report_definitions', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                MigrationForeignKey::constrain($table, 'agent_user_id', 'users', 'pm_saved_reports_agent_fk');
                MigrationForeignKey::idColumn($table, 'user_id', 'users');
                MigrationForeignKey::constrain($table, 'user_id', 'users', 'pm_saved_reports_user_fk');
                $table->string('name', 120);
                $table->json('definition');
                $table->timestamps();
                $table->index(['agent_user_id', 'name']);
            });
        }
        if (! Schema::hasTable('pm_report_builder_runs')) {
            Schema::create('pm_report_builder_runs', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                MigrationForeignKey::constrain($table, 'agent_user_id', 'users', 'pm_report_runs_agent_fk');
                MigrationForeignKey::idColumn($table, 'user_id', 'users');
                MigrationForeignKey::constrain($table, 'user_id', 'users', 'pm_report_runs_user_fk');
                $table->unsignedBigInteger('saved_report_id')->nullable();
                $table->string('dataset', 50);
                $table->string('action', 20);
                $table->string('format', 10)->nullable();
                $table->json('definition_summary')->nullable();
                $table->json('filters_summary')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['agent_user_id', 'created_at']);
                $table->index(['saved_report_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_report_builder_runs');
        Schema::dropIfExists('pm_saved_report_definitions');
    }
};
