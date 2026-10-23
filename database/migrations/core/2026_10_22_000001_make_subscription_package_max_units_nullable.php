<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_packages') || ! Schema::hasColumn('subscription_packages', 'max_units')) {
            return;
        }

        Schema::table('subscription_packages', function (Blueprint $table) {
            $table->integer('max_units')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('subscription_packages') || ! Schema::hasColumn('subscription_packages', 'max_units')) {
            return;
        }

        // Restore compatibility with the original required column without losing rows.
        \Illuminate\Support\Facades\DB::table('subscription_packages')
            ->whereNull('max_units')
            ->update(['max_units' => \Illuminate\Support\Facades\DB::raw('min_units')]);

        Schema::table('subscription_packages', function (Blueprint $table) {
            $table->integer('max_units')->nullable(false)->change();
        });
    }
};
