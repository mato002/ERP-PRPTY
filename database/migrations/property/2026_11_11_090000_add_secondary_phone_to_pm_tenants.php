<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_tenants') && ! Schema::hasColumn('pm_tenants', 'secondary_phone')) {
            Schema::table('pm_tenants', function (Blueprint $table): void {
                $table->string('secondary_phone', 64)->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_tenants') && Schema::hasColumn('pm_tenants', 'secondary_phone')) {
            Schema::table('pm_tenants', function (Blueprint $table): void {
                $table->dropColumn('secondary_phone');
            });
        }
    }
};
