<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_penalty_rules')) return;

        Schema::table('pm_penalty_rules', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_penalty_rules', 'base_scope')) {
                $table->string('base_scope', 32)->default('rent_only')->after('formula');
            }
            if (! Schema::hasColumn('pm_penalty_rules', 'minimum_balance')) {
                $table->decimal('minimum_balance', 14, 2)->nullable()->after('cap');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_penalty_rules')) return;

        Schema::table('pm_penalty_rules', function (Blueprint $table): void {
            foreach (['base_scope', 'minimum_balance'] as $column) {
                if (Schema::hasColumn('pm_penalty_rules', $column)) $table->dropColumn($column);
            }
        });
    }
};
