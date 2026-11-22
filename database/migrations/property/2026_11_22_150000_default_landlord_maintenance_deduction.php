<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_maintenance_jobs')
            && Schema::hasColumn('pm_maintenance_jobs', 'expense_borne_by')
            && Schema::hasColumn('pm_maintenance_jobs', 'deduct_from_landlord')) {
            DB::table('pm_maintenance_jobs')->where('expense_borne_by', 'landlord')->update(['deduct_from_landlord' => true]);
        }
    }

    public function down(): void
    {
        // Keep posted settlement intent intact when rolling back this data backfill.
    }
};
