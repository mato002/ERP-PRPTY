<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_invoices')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                $table->index(['property_unit_id', 'due_date'], 'pm_invoices_unit_due_idx');
            });
        }

        if (Schema::hasTable('pm_payments')) {
            Schema::table('pm_payments', function (Blueprint $table): void {
                $table->index(['pm_tenant_id', 'status', 'paid_at'], 'pm_payments_tenant_status_paid_idx');
                $table->index(['status', 'created_at'], 'pm_payments_status_created_idx');
            });
        }

        if (Schema::hasTable('pm_landlord_ledger_entries')) {
            Schema::table('pm_landlord_ledger_entries', function (Blueprint $table): void {
                $table->index(['user_id', 'occurred_at', 'id'], 'pm_landlord_ledger_user_date_idx');
            });
        }

        if (Schema::hasTable('pm_maintenance_jobs')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                $table->index(['pm_maintenance_request_id', 'updated_at'], 'pm_maint_jobs_request_updated_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_invoices')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                $table->dropIndex('pm_invoices_unit_due_idx');
            });
        }

        if (Schema::hasTable('pm_payments')) {
            Schema::table('pm_payments', function (Blueprint $table): void {
                $table->dropIndex('pm_payments_tenant_status_paid_idx');
                $table->dropIndex('pm_payments_status_created_idx');
            });
        }

        if (Schema::hasTable('pm_landlord_ledger_entries')) {
            Schema::table('pm_landlord_ledger_entries', function (Blueprint $table): void {
                $table->dropIndex('pm_landlord_ledger_user_date_idx');
            });
        }

        if (Schema::hasTable('pm_maintenance_jobs')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                $table->dropIndex('pm_maint_jobs_request_updated_idx');
            });
        }
    }
};
