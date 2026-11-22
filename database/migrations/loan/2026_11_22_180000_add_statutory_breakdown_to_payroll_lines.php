<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounting_payroll_lines')) {
            return;
        }

        Schema::table('accounting_payroll_lines', function (Blueprint $table): void {
            if (! Schema::hasColumn('accounting_payroll_lines', 'other_deductions')) {
                $table->decimal('other_deductions', 14, 2)->default(0)->after('deductions');
            }
            if (! Schema::hasColumn('accounting_payroll_lines', 'statutory_breakdown')) {
                $table->json('statutory_breakdown')->nullable()->after('other_deductions');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('accounting_payroll_lines')) {
            return;
        }
        Schema::table('accounting_payroll_lines', function (Blueprint $table): void {
            foreach (['statutory_breakdown', 'other_deductions'] as $column) {
                if (Schema::hasColumn('accounting_payroll_lines', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
