<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests')) return;
        Schema::table('pm_maintenance_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_maintenance_requests', 'sla_response_due_at')) $table->timestamp('sla_response_due_at')->nullable()->index();
            if (! Schema::hasColumn('pm_maintenance_requests', 'sla_resolution_due_at')) $table->timestamp('sla_resolution_due_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests')) return;
        Schema::table('pm_maintenance_requests', function (Blueprint $table): void {
            $drop = [];
            foreach (['sla_response_due_at', 'sla_resolution_due_at'] as $column) if (Schema::hasColumn('pm_maintenance_requests', $column)) $drop[] = $column;
            if ($drop !== []) $table->dropColumn($drop);
        });
    }
};
