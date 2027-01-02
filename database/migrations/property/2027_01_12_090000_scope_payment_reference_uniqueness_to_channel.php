<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_payments') || ! Schema::hasColumn('pm_payments', 'channel') || ! Schema::hasColumn('pm_payments', 'external_ref')) {
            return;
        }

        try {
            Schema::table('pm_payments', fn (Blueprint $table) => $table->dropUnique('pm_payments_external_ref_unique'));
        } catch (\Throwable) {
            // Fresh installs or databases where the old index was not created.
        }

        $duplicates = DB::table('pm_payments')->select('channel', 'external_ref')
            ->whereNotNull('external_ref')->where('external_ref', '!=', '')
            ->groupBy('channel', 'external_ref')->havingRaw('COUNT(*) > 1')->get();
        foreach ($duplicates as $duplicate) {
            $ids = DB::table('pm_payments')->where('channel', $duplicate->channel)
                ->where('external_ref', $duplicate->external_ref)->orderByDesc('id')->pluck('id');
            $ids->slice(1)->each(fn ($id) => DB::table('pm_payments')->where('id', $id)
                ->update(['external_ref' => $duplicate->external_ref.'-DUP-'.$id]));
        }

        Schema::table('pm_payments', fn (Blueprint $table) => $table->unique(['channel', 'external_ref'], 'pm_payments_channel_external_ref_unique'));

        if (Schema::hasTable('pm_tenant_deposits') && Schema::hasColumn('pm_tenant_deposits', 'pm_payment_id')) {
            try { Schema::table('pm_tenant_deposits', fn (Blueprint $table) => $table->dropUnique('pm_tenant_deposits_pm_payment_id_unique')); } catch (\Throwable) {}
            try { Schema::table('pm_tenant_deposits', fn (Blueprint $table) => $table->index('pm_payment_id', 'pm_tenant_deposits_payment_idx')); } catch (\Throwable) {}
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_payments')) return;
        try {
            Schema::table('pm_payments', fn (Blueprint $table) => $table->dropUnique('pm_payments_channel_external_ref_unique'));
        } catch (\Throwable) {}
        Schema::table('pm_payments', fn (Blueprint $table) => $table->unique('external_ref', 'pm_payments_external_ref_unique'));
    }
};
