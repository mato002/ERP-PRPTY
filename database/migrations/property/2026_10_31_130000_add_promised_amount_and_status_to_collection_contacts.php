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
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'promised_amount')) {
                $table->decimal('promised_amount', 14, 2)->nullable();
            }
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'promise_paid_amount')) {
                $table->decimal('promise_paid_amount', 14, 2)->nullable();
            }
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'promise_status')) {
                $table->string('promise_status', 24)->nullable();
            }
            if (! Schema::hasColumn('pm_tenant_collection_contacts', 'promise_status_updated_at')) {
                $table->dateTime('promise_status_updated_at')->nullable();
            }
        });

        DB::table('pm_tenant_collection_contacts')
            ->where('outcome', 'promise_to_pay')
            ->whereNull('promise_status')
            ->update(['promise_status' => 'needs_review']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_tenant_collection_contacts')) {
            return;
        }

        $columns = array_values(array_filter(
            ['promised_amount', 'promise_paid_amount', 'promise_status', 'promise_status_updated_at'],
            static fn (string $column): bool => Schema::hasColumn('pm_tenant_collection_contacts', $column),
        ));
        if ($columns !== []) {
            Schema::table('pm_tenant_collection_contacts', static function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
