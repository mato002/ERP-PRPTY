<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_leases')) {
            return;
        }
        $columns = [
            'escalation_rate_percent' => fn (Blueprint $table) => $table->decimal('escalation_rate_percent', 5, 2)->nullable(),
            'max_occupants' => fn (Blueprint $table) => $table->unsignedSmallInteger('max_occupants')->nullable(),
            'max_adults' => fn (Blueprint $table) => $table->unsignedSmallInteger('max_adults')->nullable(),
            'max_children' => fn (Blueprint $table) => $table->unsignedSmallInteger('max_children')->nullable(),
            'guarantor_name' => fn (Blueprint $table) => $table->string('guarantor_name', 160)->nullable(),
            'guarantor_phone' => fn (Blueprint $table) => $table->string('guarantor_phone', 64)->nullable(),
            'witness_name' => fn (Blueprint $table) => $table->string('witness_name', 160)->nullable(),
            'witness_phone' => fn (Blueprint $table) => $table->string('witness_phone', 64)->nullable(),
        ];
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('pm_leases', $name)) {
                Schema::table('pm_leases', $add);
            }
        }
    }

    public function down(): void
    {
        $columns = ['escalation_rate_percent', 'max_occupants', 'max_adults', 'max_children', 'guarantor_name', 'guarantor_phone', 'witness_name', 'witness_phone'];
        foreach ($columns as $column) {
            if (Schema::hasTable('pm_leases') && Schema::hasColumn('pm_leases', $column)) {
                Schema::table('pm_leases', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
