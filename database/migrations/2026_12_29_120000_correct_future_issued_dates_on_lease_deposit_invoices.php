<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_invoices')
            || ! Schema::hasColumn('pm_invoices', 'issue_date')
            || ! Schema::hasColumn('pm_invoices', 'created_at')
            || ! Schema::hasColumn('pm_invoices', 'description')) {
            return;
        }

        DB::table('pm_invoices')
            ->where('description', 'like', '[Lease Deposit Charge]%')
            ->whereNotNull('created_at')
            ->whereRaw('DATE(issue_date) > DATE(created_at)')
            ->update(['issue_date' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        // Issued dates are historical accounting data and are not safely reversible.
    }
};
