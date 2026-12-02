<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_leases')) {
            return;
        }

        Schema::table('pm_leases', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_leases', 'transfer_from_lease_id')) {
                $table->unsignedBigInteger('transfer_from_lease_id')->nullable()->index();
            }
            if (! Schema::hasColumn('pm_leases', 'transfer_to_lease_id')) {
                $table->unsignedBigInteger('transfer_to_lease_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_leases')) {
            return;
        }

        Schema::table('pm_leases', function (Blueprint $table): void {
            foreach (['transfer_from_lease_id', 'transfer_to_lease_id'] as $column) {
                if (Schema::hasColumn('pm_leases', $column)) {
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                }
            }
        });
    }
};
