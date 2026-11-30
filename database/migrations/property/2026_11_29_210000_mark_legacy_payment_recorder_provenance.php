<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_payments') || ! Schema::hasColumn('pm_payments', 'meta')) return;

        DB::table('pm_payments')->select(['id', 'meta'])->orderBy('id')->chunkById(500, function ($payments): void {
            foreach ($payments as $payment) {
                $meta = is_array($payment->meta) ? $payment->meta : json_decode((string) $payment->meta, true);
                if (! is_array($meta) || ! empty($meta['recorded_by_user_id']) || ! empty($meta['recorded_by_name']) || ! empty($meta['recorded_by_status'])) continue;
                $meta['recorded_by_status'] = 'legacy_unattributed';
                DB::table('pm_payments')->where('id', $payment->id)->update(['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_payments') || ! Schema::hasColumn('pm_payments', 'meta')) return;

        DB::table('pm_payments')->select(['id', 'meta'])->orderBy('id')->chunkById(500, function ($payments): void {
            foreach ($payments as $payment) {
                $meta = is_array($payment->meta) ? $payment->meta : json_decode((string) $payment->meta, true);
                if (! is_array($meta) || ($meta['recorded_by_status'] ?? null) !== 'legacy_unattributed') continue;
                unset($meta['recorded_by_status']);
                DB::table('pm_payments')->where('id', $payment->id)->update(['meta' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        });
    }
};
