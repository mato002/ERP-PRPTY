<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['pm_invoices', 'pm_payments'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'currency')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->char('currency', 3)->default('KES');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['pm_invoices', 'pm_payments'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'currency')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('currency');
                });
            }
        }
    }
};
