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

        // MySQL does not permit AUTO_INCREMENT columns in generated expressions.
        // The canonical schema defines pm_lease_id as a nullable FK, but some
        // existing installations have drifted and expose it as AUTO_INCREMENT.
        // In that case, use the invoice's tenant as the stable billing owner key.
        $leaseColumn = 'pm_lease_id';
        if (DB::getDriverName() === 'mysql') {
            $leaseDefinition = DB::selectOne(
                'SELECT EXTRA FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['pm_invoices', 'pm_lease_id']
            );
            if (str_contains(strtolower((string) ($leaseDefinition->EXTRA ?? '')), 'auto_increment')) {
                if (! Schema::hasColumn('pm_invoices', 'pm_tenant_id')) {
                    throw new RuntimeException('Cannot safely create monthly rent uniqueness: pm_lease_id is AUTO_INCREMENT and pm_tenant_id is unavailable.');
                }
                $leaseColumn = 'pm_tenant_id';
            }
        }

        $duplicates = DB::table('pm_invoices')
            ->select($leaseColumn, 'property_unit_id', 'billing_period', DB::raw('COUNT(*) as row_count'))
            ->where('invoice_type', 'rent')
            ->where('invoice_kind', 'invoice')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull($leaseColumn)
            ->whereNotNull('property_unit_id')
            ->whereNotNull('billing_period')
            ->when(Schema::hasColumn('pm_invoices', 'deleted_at'), fn ($query) => $query->whereNull('deleted_at'))
            ->groupBy($leaseColumn, 'property_unit_id', 'billing_period')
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
                DB::statement("ALTER TABLE pm_invoices ADD rent_billing_unique_key VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN invoice_type = 'rent' AND invoice_kind = 'invoice' AND status <> 'cancelled' AND {$leaseColumn} IS NOT NULL AND property_unit_id IS NOT NULL AND billing_period IS NOT NULL{$notDeleted} THEN CONCAT({$leaseColumn}, ':', property_unit_id, ':', billing_period) ELSE NULL END) STORED");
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
