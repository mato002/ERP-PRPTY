<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_landlord_remittance_requests')
            && (! Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_path')
                || ! Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_original_name'))) {
            Schema::table('pm_landlord_remittance_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_path')) {
                    $table->string('receipt_path', 512)->nullable();
                }
                if (! Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_original_name')) {
                    $table->string('receipt_original_name', 255)->nullable();
                }
            });
        }

        if (Schema::hasTable('pm_landlord_ledger_entries')
            && ! collect(Schema::getIndexes('pm_landlord_ledger_entries'))->contains(fn (array $index) => ($index['name'] ?? '') === 'pm_landlord_ledger_owner_ref_idx')) {
            Schema::table('pm_landlord_ledger_entries', function (Blueprint $table): void {
                $table->index(
                    ['user_id', 'property_id', 'reference_type', 'reference_id', 'occurred_at'],
                    'pm_landlord_ledger_owner_ref_idx'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_landlord_remittance_requests')) {
            Schema::table('pm_landlord_remittance_requests', function (Blueprint $table): void {
                $columns = array_values(array_filter([
                    Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_path') ? 'receipt_path' : null,
                    Schema::hasColumn('pm_landlord_remittance_requests', 'receipt_original_name') ? 'receipt_original_name' : null,
                ]));
                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
        if (Schema::hasTable('pm_landlord_ledger_entries')
            && collect(Schema::getIndexes('pm_landlord_ledger_entries'))->contains(fn (array $index) => ($index['name'] ?? '') === 'pm_landlord_ledger_owner_ref_idx')) {
            Schema::table('pm_landlord_ledger_entries', function (Blueprint $table): void {
                $table->dropIndex('pm_landlord_ledger_owner_ref_idx');
            });
        }
    }
};
