<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_tenant_collection_contacts')) {
            return;
        }

        Schema::table('pm_tenant_collection_contacts', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'follow_up_at')) {
                $table->date('follow_up_at')->nullable();
            }
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'follow_up_completed_at')) {
                $table->dateTime('follow_up_completed_at')->nullable();
            }
            $table->index(['follow_up_at', 'follow_up_completed_at'], 'tenant_collection_follow_up_idx');
        });

        DB::table('pm_tenant_collection_contacts')
            ->where('outcome', 'promise_to_pay')
            ->whereNull('follow_up_at')
            ->whereNotNull('promised_payment_date')
            ->update(['follow_up_at' => DB::raw('promised_payment_date')]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_tenant_collection_contacts')) {
            return;
        }

        Schema::table('pm_tenant_collection_contacts', function (Blueprint $table): void {
            if (Schema::hasColumn('pm_tenant_collection_contacts', 'follow_up_at') && Schema::hasColumn('pm_tenant_collection_contacts', 'follow_up_completed_at')) {
                $table->dropIndex('tenant_collection_follow_up_idx');
            }
            $columns = array_values(array_filter(
                ['follow_up_at', 'follow_up_completed_at'],
                static fn (string $column): bool => Schema::hasColumn('pm_tenant_collection_contacts', $column),
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
