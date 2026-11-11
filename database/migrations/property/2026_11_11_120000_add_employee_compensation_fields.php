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
            if (! Schema::hasColumn('employees', 'pay_basis')) $table->string('pay_basis', 24)->nullable();
            if (! Schema::hasColumn('employees', 'pay_rate')) $table->decimal('pay_rate', 12, 2)->nullable();
            if (! Schema::hasColumn('employees', 'pay_frequency')) $table->string('pay_frequency', 24)->nullable();
            if (! Schema::hasColumn('employees', 'next_of_kin_relationship')) $table->string('next_of_kin_relationship', 80)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees')) return;
        Schema::table('employees', function (Blueprint $table): void {
            foreach (['pay_basis', 'pay_rate', 'pay_frequency', 'next_of_kin_relationship'] as $column) {
                if (Schema::hasColumn('employees', $column)) $table->dropColumn($column);
            }
        });
    }
};
