<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests')) {
            return;
        }

        Schema::table('pm_maintenance_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_maintenance_requests', 'resolution_notes')) {
                $table->text('resolution_notes')->nullable();
            }
            if (! Schema::hasColumn('pm_maintenance_requests', 'resolved_at')) {
                $table->timestamp('resolved_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests')) {
            return;
        }

        Schema::table('pm_maintenance_requests', function (Blueprint $table): void {
            foreach (['resolution_notes', 'resolved_at'] as $column) {
                if (Schema::hasColumn('pm_maintenance_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
