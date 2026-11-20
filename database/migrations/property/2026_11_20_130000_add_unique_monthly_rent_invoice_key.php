<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_invoices') || ! Schema::hasColumn('pm_invoices', 'billing_period')) {
            return;
        }

        $duplicates = DB::table('pm_invoices')
            ->select('pm_lease_id', 'property_unit_id', 'billing_period', DB::raw('COUNT(*) as row_count'))
            ->where('invoice_type', 'rent')
            ->where('invoice_kind', 'invoice')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('pm_lease_id')
            ->whereNotNull('property_unit_id')
            ->whereNotNull('billing_period')
            ->when(Schema::hasColumn('pm_invoices', 'deleted_at'), fn ($query) => $query->whereNull('deleted_at'))
            ->groupBy('pm_lease_id', 'property_unit_id', 'billing_period')
            ->havingRaw('COUNT(*) > 1')
            ->limit(10)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException('Cannot add monthly rent uniqueness while duplicate active invoices exist. Resolve lease/unit/month groups first: '.json_encode($duplicates->toArray()));
        }

        $driver = DB::getDriverName();
        $hasIndex = collect(Schema::getIndexes('pm_invoices'))
            ->contains(fn (array $index): bool => ($index['name'] ?? '') === 'pm_invoices_monthly_rent_unique');
        if ($driver === 'mysql') {
            if (! Schema::hasColumn('pm_invoices', 'rent_billing_unique_key')) {
                $notDeleted = Schema::hasColumn('pm_invoices', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
                DB::statement("ALTER TABLE pm_invoices ADD rent_billing_unique_key VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN invoice_type = 'rent' AND invoice_kind = 'invoice' AND status <> 'cancelled' AND pm_lease_id IS NOT NULL AND property_unit_id IS NOT NULL AND billing_period IS NOT NULL{$notDeleted} THEN CONCAT(pm_lease_id, ':', property_unit_id, ':', billing_period) ELSE NULL END) STORED");
            }
            if (! $hasIndex) {
                Schema::table('pm_invoices', function ($table): void {
                    $table->unique('rent_billing_unique_key', 'pm_invoices_monthly_rent_unique');
                });
            }
        } elseif ($driver === 'sqlite') {
            if (! $hasIndex) {
                DB::statement("CREATE UNIQUE INDEX pm_invoices_monthly_rent_unique ON pm_invoices (pm_lease_id, property_unit_id, billing_period) WHERE invoice_type = 'rent' AND invoice_kind = 'invoice' AND status <> 'cancelled' AND pm_lease_id IS NOT NULL AND property_unit_id IS NOT NULL AND billing_period IS NOT NULL".(Schema::hasColumn('pm_invoices', 'deleted_at') ? ' AND deleted_at IS NULL' : ''));
            }
        } elseif ($driver === 'pgsql') {
            if (! $hasIndex) {
                DB::statement("CREATE UNIQUE INDEX pm_invoices_monthly_rent_unique ON pm_invoices (pm_lease_id, property_unit_id, billing_period) WHERE invoice_type = 'rent' AND invoice_kind = 'invoice' AND status <> 'cancelled' AND pm_lease_id IS NOT NULL AND property_unit_id IS NOT NULL AND billing_period IS NOT NULL".(Schema::hasColumn('pm_invoices', 'deleted_at') ? ' AND deleted_at IS NULL' : ''));
            }
        } else {
            throw new RuntimeException('Monthly rent uniqueness is not configured for database driver '.$driver.'.');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_invoices')) {
            return;
        }
        $driver = DB::getDriverName();
        if (in_array($driver, ['sqlite', 'pgsql'], true)) {
            DB::statement('DROP INDEX IF EXISTS pm_invoices_monthly_rent_unique');
        } elseif ($driver === 'mysql') {
            if (collect(Schema::getIndexes('pm_invoices'))->contains(fn (array $index) => ($index['name'] ?? '') === 'pm_invoices_monthly_rent_unique')) {
                Schema::table('pm_invoices', fn ($table) => $table->dropUnique('pm_invoices_monthly_rent_unique'));
            }
            if (Schema::hasColumn('pm_invoices', 'rent_billing_unique_key')) {
                Schema::table('pm_invoices', fn ($table) => $table->dropColumn('rent_billing_unique_key'));
            }
        }
    }
};
