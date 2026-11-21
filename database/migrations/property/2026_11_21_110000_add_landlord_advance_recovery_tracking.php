<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_landlord_payout_items') && ! Schema::hasColumn('pm_landlord_payout_items', 'recovered_amount')) {
            Schema::table('pm_landlord_payout_items', function (Blueprint $table): void {
                $table->decimal('recovered_amount', 14, 2)->default(0)->after('advance_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_landlord_payout_items') && Schema::hasColumn('pm_landlord_payout_items', 'recovered_amount')) {
            Schema::table('pm_landlord_payout_items', fn (Blueprint $table) => $table->dropColumn('recovered_amount'));
        }
    }
};
