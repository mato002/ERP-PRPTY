<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) return;
        Schema::table('employees', function (Blueprint $table): void {
            if (! Schema::hasColumn('employees', 'tax_residency')) $table->string('tax_residency', 20)->default('resident');
            if (! Schema::hasColumn('employees', 'additional_pension_contribution')) $table->decimal('additional_pension_contribution', 12, 2)->default(0);
            if (! Schema::hasColumn('employees', 'post_retirement_medical_fund')) $table->decimal('post_retirement_medical_fund', 12, 2)->default(0);
            if (! Schema::hasColumn('employees', 'mortgage_interest')) $table->decimal('mortgage_interest', 12, 2)->default(0);
            if (! Schema::hasColumn('employees', 'insurance_premiums')) $table->decimal('insurance_premiums', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees')) return;
        Schema::table('employees', function (Blueprint $table): void {
            foreach (['tax_residency', 'additional_pension_contribution', 'post_retirement_medical_fund', 'mortgage_interest', 'insurance_premiums'] as $column) {
                if (Schema::hasColumn('employees', $column)) $table->dropColumn($column);
            }
        });
    }
};
