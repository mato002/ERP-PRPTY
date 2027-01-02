<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('property_landlord')) {
            Schema::table('property_landlord', function (Blueprint $table): void {
                foreach (['remit_rent', 'remit_water', 'remit_garbage', 'remit_service_charge', 'commission_rent', 'commission_water', 'commission_garbage', 'commission_service_charge'] as $column) {
                    if (! Schema::hasColumn('property_landlord', $column)) $table->boolean($column)->default(true);
                }
                if (! Schema::hasColumn('property_landlord', 'repair_policy')) $table->string('repair_policy', 32)->default('landlord_auto_deduct');
                if (! Schema::hasColumn('property_landlord', 'collection_mode')) $table->string('collection_mode', 24)->default('agency_collects');
                if (! Schema::hasColumn('property_landlord', 'commission_type')) $table->string('commission_type', 24)->default('percentage');
                if (! Schema::hasColumn('property_landlord', 'fixed_commission_amount')) $table->decimal('fixed_commission_amount', 14, 2)->default(0);
            });
            if (Schema::hasColumn('property_landlord', 'commission_basis')) {
                DB::table('property_landlord')->where('commission_basis', 'rent_only')->update([
                    'commission_water' => false, 'commission_garbage' => false, 'commission_service_charge' => false,
                ]);
            }
        }

        if (Schema::hasTable('pm_maintenance_jobs')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_maintenance_jobs', 'repair_policy')) $table->string('repair_policy', 32)->default('landlord_auto_deduct');
                if (! Schema::hasColumn('pm_maintenance_jobs', 'landlord_approved_at')) $table->timestamp('landlord_approved_at')->nullable();
            });
        }

        if (Schema::hasTable('pm_landlord_commission_invoices')) {
            Schema::table('pm_landlord_commission_invoices', function (Blueprint $table): void {
                if (Schema::hasColumn('pm_landlord_commission_invoices', 'payout_item_id')) $table->unsignedBigInteger('payout_item_id')->nullable()->change();
                if (! Schema::hasColumn('pm_landlord_commission_invoices', 'source_key')) $table->string('source_key', 120)->nullable()->unique();
                if (! Schema::hasColumn('pm_landlord_commission_invoices', 'collection_mode')) $table->string('collection_mode', 24)->default('agency_collects');
            });
            foreach (DB::table('pm_landlord_commission_invoices')->whereNull('source_key')->get(['id', 'payout_item_id']) as $invoice) {
                DB::table('pm_landlord_commission_invoices')->where('id', $invoice->id)->update([
                    'source_key' => 'payout:'.(int) $invoice->payout_item_id,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Agreement and approval snapshots are retained to preserve posted financial history.
    }
};
