<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pm_listing_applications', 'pm_tenant_id')) {
            Schema::table('pm_listing_applications', function (Blueprint $table): void {
                $table->foreignId('pm_tenant_id')->nullable()->after('property_unit_id')->constrained('pm_tenants')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pm_listing_applications', 'pm_tenant_id')) {
            Schema::table('pm_listing_applications', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('pm_tenant_id');
            });
        }
    }
};
