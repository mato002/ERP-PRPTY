<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pm_leases') && ! Schema::hasColumn('pm_leases', 'penalty_grace_days')) {
            Schema::table('pm_leases', function (Blueprint $table) {
                $table->unsignedSmallInteger('penalty_grace_days')->nullable()->after('rent_due_day');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_leases') && Schema::hasColumn('pm_leases', 'penalty_grace_days')) {
            Schema::table('pm_leases', function (Blueprint $table) {
                $table->dropColumn('penalty_grace_days');
            });
        }
    }
};
