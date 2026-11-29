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
            if (! Schema::hasColumn('pm_maintenance_requests', 'report_source')) {
                $table->string('report_source', 32)->nullable();
            }
            if (! Schema::hasColumn('pm_maintenance_requests', 'cost_bearer')) {
                $table->string('cost_bearer', 24)->nullable();
            }
            if (! Schema::hasColumn('pm_maintenance_requests', 'access_instructions')) {
                $table->text('access_instructions')->nullable();
            }
            if (! Schema::hasColumn('pm_maintenance_requests', 'estimated_cost')) {
                $table->decimal('estimated_cost', 14, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests')) {
            return;
        }

        Schema::table('pm_maintenance_requests', function (Blueprint $table): void {
            foreach (['report_source', 'cost_bearer', 'access_instructions', 'estimated_cost'] as $column) {
                if (Schema::hasColumn('pm_maintenance_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
