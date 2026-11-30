<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_report_builder_runs') && ! Schema::hasColumn('pm_report_builder_runs', 'filters_summary')) {
            Schema::table('pm_report_builder_runs', function (Blueprint $table): void { $table->json('filters_summary')->nullable()->after('definition_summary'); });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_report_builder_runs') && Schema::hasColumn('pm_report_builder_runs', 'filters_summary')) {
            Schema::table('pm_report_builder_runs', function (Blueprint $table): void { $table->dropColumn('filters_summary'); });
        }
    }
};
