<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_landlord_payout_items') || Schema::hasColumn('pm_landlord_payout_items', 'settlement_lock_key')) return;

        Schema::table('pm_landlord_payout_items', function (Blueprint $table): void {
            $table->char('settlement_lock_key', 64)->nullable()->unique('pm_landlord_payout_items_settlement_lock_uq');
        });

        if (! Schema::hasTable('pm_landlord_payouts')) return;
        $groups = DB::table('pm_landlord_payout_items as item')
            ->join('pm_landlord_payouts as payout', 'payout.id', '=', 'item.payout_id')
            ->where('item.line_type', 'remittance')
            ->whereNotNull('item.period_month')->whereNotNull('item.property_id')
            ->whereIn('payout.status', ['draft', 'approved', 'paid'])
            ->select(['payout.agent_user_id', 'item.landlord_id', 'item.property_id', 'item.period_month', DB::raw('COUNT(*) as row_count')])
            ->groupBy('payout.agent_user_id', 'item.landlord_id', 'item.property_id', 'item.period_month')
            ->get();

        foreach ($groups as $group) {
            // Preserve historical duplicate rows for review; only uniquely active periods get keys.
            if ((int) $group->row_count !== 1) continue;
            $key = hash('sha256', implode(':', [(int) $group->agent_user_id, (int) $group->landlord_id, (int) $group->property_id, (string) $group->period_month]));
            $itemIds = DB::table('pm_landlord_payout_items as item')
                ->join('pm_landlord_payouts as payout', 'payout.id', '=', 'item.payout_id')
                ->where('payout.agent_user_id', $group->agent_user_id)
                ->where('item.landlord_id', $group->landlord_id)
                ->where('item.property_id', $group->property_id)
                ->where('item.period_month', $group->period_month)
                ->where('item.line_type', 'remittance')
                ->pluck('item.id');
            DB::table('pm_landlord_payout_items')->whereIn('id', $itemIds)->update(['settlement_lock_key' => $key]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_landlord_payout_items') && Schema::hasColumn('pm_landlord_payout_items', 'settlement_lock_key')) {
            Schema::table('pm_landlord_payout_items', function (Blueprint $table): void {
                $table->dropUnique('pm_landlord_payout_items_settlement_lock_uq');
                $table->dropColumn('settlement_lock_key');
            });
        }
    }
};
