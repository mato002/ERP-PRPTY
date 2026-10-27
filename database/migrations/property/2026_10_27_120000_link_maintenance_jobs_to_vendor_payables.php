<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_maintenance_jobs') && ! Schema::hasColumn('pm_maintenance_jobs', 'tenant_charge_invoice_id')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                $table->foreignId('tenant_charge_invoice_id')->nullable()->unique('pm_maintenance_jobs_tenant_invoice_unique')
                    ->constrained('pm_invoices')->nullOnDelete();
            });
        }
        if (Schema::hasTable('pm_ezen_bills') && ! Schema::hasColumn('pm_ezen_bills', 'pm_maintenance_job_id')) {
            Schema::table('pm_ezen_bills', function (Blueprint $table): void {
                $table->foreignId('pm_maintenance_job_id')->nullable()->unique('pm_ezen_bills_maintenance_job_unique')
                    ->constrained('pm_maintenance_jobs')->nullOnDelete();
            });
        }

        if (Schema::hasTable('pm_property_expense_requisitions') && ! Schema::hasColumn('pm_property_expense_requisitions', 'pm_maintenance_job_id')) {
            Schema::table('pm_property_expense_requisitions', function (Blueprint $table): void {
                $table->foreignId('pm_maintenance_job_id')->nullable()->index('pm_expense_reqs_maintenance_job_idx')
                    ->constrained('pm_maintenance_jobs')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_maintenance_jobs') && Schema::hasColumn('pm_maintenance_jobs', 'tenant_charge_invoice_id')) {
            Schema::table('pm_maintenance_jobs', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_charge_invoice_id'));
        }
        if (Schema::hasTable('pm_property_expense_requisitions') && Schema::hasColumn('pm_property_expense_requisitions', 'pm_maintenance_job_id')) {
            Schema::table('pm_property_expense_requisitions', fn (Blueprint $table) => $table->dropConstrainedForeignId('pm_maintenance_job_id'));
        }
        if (Schema::hasTable('pm_ezen_bills') && Schema::hasColumn('pm_ezen_bills', 'pm_maintenance_job_id')) {
            Schema::table('pm_ezen_bills', fn (Blueprint $table) => $table->dropConstrainedForeignId('pm_maintenance_job_id'));
        }
    }
};
