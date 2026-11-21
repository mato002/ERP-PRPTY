<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pm_finance_audit_logs', 'pm_accounting_audit_logs'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'old_values')) {
                    $table->json('old_values')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'new_values')) {
                    $table->json('new_values')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'ip_address')) {
                    $table->string('ip_address', 45)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'user_agent')) {
                    $table->text('user_agent')->nullable();
                }
            });
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['pm_finance_audit_logs', 'pm_accounting_audit_logs', 'pm_accounting_entries'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }
            foreach (['update', 'delete'] as $operation) {
                $trigger = $tableName.'_block_'.$operation;
                DB::unprepared('DROP TRIGGER IF EXISTS `'.$trigger.'`');
                $event = strtoupper($operation);
                DB::unprepared(
                    'CREATE TRIGGER `'.$trigger.'` BEFORE '.$event.' ON `'.$tableName.'` FOR EACH ROW '
                    .'SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'Financial audit and posted ledger records are immutable\''
                );
            }
        }
    }

    public function down(): void
    {
        foreach (['pm_finance_audit_logs', 'pm_accounting_audit_logs', 'pm_accounting_entries'] as $tableName) {
            if (DB::getDriverName() === 'mysql') {
                DB::unprepared('DROP TRIGGER IF EXISTS `'.$tableName.'_block_update`');
                DB::unprepared('DROP TRIGGER IF EXISTS `'.$tableName.'_block_delete`');
            }
            if (! in_array($tableName, ['pm_finance_audit_logs', 'pm_accounting_audit_logs'], true) || ! Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                foreach (['old_values', 'new_values', 'ip_address', 'user_agent'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
