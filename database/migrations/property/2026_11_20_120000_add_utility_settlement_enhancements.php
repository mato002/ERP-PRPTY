<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('properties') && ! Schema::hasColumn('properties', 'payment_allocation_mode')) {
            Schema::table('properties', function (Blueprint $table): void {
                $table->string('payment_allocation_mode', 32)->default('utilities_first');
            });
        }

        foreach (['expense_definitions', 'pm_water_readings', 'pm_unit_utility_charges', 'pm_invoice_items'] as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'tax_type')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('tax_type', 24)->default('pass_through');
            });
        }

        foreach (['pm_water_readings', 'pm_unit_utility_charges'] as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'photo_path')) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('photo_path', 512)->nullable();
            });
        }

        if (Schema::hasTable('expense_definitions') && ! Schema::hasColumn('expense_definitions', 'amount_mode')) {
            Schema::table('expense_definitions', function (Blueprint $table): void {
                $table->string('amount_mode', 32)->default('fixed');
            });
        }

        if (Schema::hasTable('pm_tenant_moveout_cases') && ! Schema::hasColumn('pm_tenant_moveout_cases', 'final_utility_invoice_id')) {
            Schema::table('pm_tenant_moveout_cases', function (Blueprint $table): void {
                $table->unsignedBigInteger('final_utility_invoice_id')->nullable();
                $table->timestamp('utilities_settled_at')->nullable();
            });
        }
        if (Schema::hasTable('pm_lease_deposit_deductions')) {
            Schema::table('pm_lease_deposit_deductions', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_lease_deposit_deductions', 'pm_invoice_id')) {
                    $table->foreignId('pm_invoice_id')->nullable()->after('pm_lease_id')->constrained('pm_invoices')->nullOnDelete();
                }
                if (! Schema::hasColumn('pm_lease_deposit_deductions', 'pm_payment_id')) {
                    $table->foreignId('pm_payment_id')->nullable()->after('pm_invoice_id')->constrained('pm_payments')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_lease_deposit_deductions')) {
            Schema::table('pm_lease_deposit_deductions', function (Blueprint $table): void {
                foreach (['pm_payment_id', 'pm_invoice_id'] as $column) {
                    if (Schema::hasColumn('pm_lease_deposit_deductions', $column)) {
                        $table->dropConstrainedForeignId($column);
                    }
                }
            });
        }
        if (Schema::hasTable('pm_tenant_moveout_cases')) {
            Schema::table('pm_tenant_moveout_cases', function (Blueprint $table): void {
                foreach (['final_utility_invoice_id', 'utilities_settled_at'] as $column) {
                    if (Schema::hasColumn('pm_tenant_moveout_cases', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
        foreach (['pm_water_readings', 'pm_unit_utility_charges'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    foreach (['photo_path', 'tax_type'] as $column) {
                        if (Schema::hasColumn($tableName, $column)) {
                            $table->dropColumn($column);
                        }
                    }
                });
            }
        }
        foreach (['expense_definitions', 'pm_invoice_items'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'tax_type')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('tax_type'));
            }
        }
        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'payment_allocation_mode')) {
            Schema::table('properties', fn (Blueprint $table) => $table->dropColumn('payment_allocation_mode'));
        }
    }
};
