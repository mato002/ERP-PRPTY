<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_unit_movements')) {
            return;
        }

        Schema::table('pm_unit_movements', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_unit_movements', 'inspection_checklist')) {
                $table->json('inspection_checklist')->nullable();
            }
            if (! Schema::hasColumn('pm_unit_movements', 'inspection_photos')) {
                $table->json('inspection_photos')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_unit_movements')) {
            return;
        }

        Schema::table('pm_unit_movements', function (Blueprint $table): void {
            foreach (['inspection_checklist', 'inspection_photos'] as $column) {
                if (Schema::hasColumn('pm_unit_movements', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
