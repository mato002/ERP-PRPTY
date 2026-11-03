<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_maintenance_jobs')) return;
        Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_maintenance_jobs', 'scheduled_for')) $table->date('scheduled_for')->nullable();
            if (! Schema::hasColumn('pm_maintenance_jobs', 'actual_amount')) $table->decimal('actual_amount', 14, 2)->nullable();
            if (! Schema::hasColumn('pm_maintenance_jobs', 'labor_minutes')) $table->unsignedInteger('labor_minutes')->nullable();
            if (! Schema::hasColumn('pm_maintenance_jobs', 'materials_used')) $table->text('materials_used')->nullable();
            if (! Schema::hasColumn('pm_maintenance_jobs', 'completion_notes')) $table->text('completion_notes')->nullable();
            if (! Schema::hasColumn('pm_maintenance_jobs', 'completion_checklist')) $table->json('completion_checklist')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_maintenance_jobs')) return;
        Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
            foreach (['scheduled_for', 'actual_amount', 'labor_minutes', 'materials_used', 'completion_notes', 'completion_checklist'] as $column) {
                if (Schema::hasColumn('pm_maintenance_jobs', $column)) $table->dropColumn($column);
            }
        });
    }
};
