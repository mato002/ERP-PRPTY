<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_tenant_deposit_refunds')) return;
        Schema::table('pm_tenant_deposit_refunds', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_tenant_deposit_refunds', 'payment_method')) $table->string('payment_method', 24)->default('bank');
            if (! Schema::hasColumn('pm_tenant_deposit_refunds', 'transaction_reference')) $table->string('transaction_reference', 128)->nullable();
            if (! Schema::hasColumn('pm_tenant_deposit_refunds', 'pm_lease_id')) $table->foreignId('pm_lease_id')->nullable()->constrained('pm_leases')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_tenant_deposit_refunds')) return;
        Schema::table('pm_tenant_deposit_refunds', function (Blueprint $table): void {
            foreach (['payment_method', 'transaction_reference'] as $column) if (Schema::hasColumn('pm_tenant_deposit_refunds', $column)) $table->dropColumn($column);
            if (Schema::hasColumn('pm_tenant_deposit_refunds', 'pm_lease_id')) $table->dropConstrainedForeignId('pm_lease_id');
        });
    }
};
