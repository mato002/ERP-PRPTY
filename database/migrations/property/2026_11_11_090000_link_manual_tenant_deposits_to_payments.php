<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_tenant_deposits') || Schema::hasColumn('pm_tenant_deposits', 'pm_payment_id')) {
            return;
        }

        Schema::table('pm_tenant_deposits', function (Blueprint $table): void {
            $table->foreignId('pm_payment_id')->nullable()->unique()->after('tenant_id')->constrained('pm_payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_tenant_deposits') || ! Schema::hasColumn('pm_tenant_deposits', 'pm_payment_id')) {
            return;
        }

        Schema::table('pm_tenant_deposits', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pm_payment_id');
        });
    }
};
