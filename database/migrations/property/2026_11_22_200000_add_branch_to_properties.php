<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('properties') && ! Schema::hasColumn('properties', 'branch')) {
            Schema::table('properties', fn (Blueprint $table) => $table->string('branch', 128)->nullable()->after('zone')->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'branch')) {
            Schema::table('properties', fn (Blueprint $table) => $table->dropColumn('branch'));
        }
    }
};
