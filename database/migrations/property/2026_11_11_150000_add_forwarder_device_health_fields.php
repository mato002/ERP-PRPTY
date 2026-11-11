<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_forwarder_tokens')) {
            return;
        }

        Schema::table('pm_forwarder_tokens', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_forwarder_tokens', 'last_ping_at')) {
                $table->timestamp('last_ping_at')->nullable()->after('last_used_ip');
            }
            if (! Schema::hasColumn('pm_forwarder_tokens', 'last_battery_percent')) {
                $table->unsignedTinyInteger('last_battery_percent')->nullable()->after('last_ping_at');
            }
            if (! Schema::hasColumn('pm_forwarder_tokens', 'device_name')) {
                $table->string('device_name', 120)->nullable()->after('last_battery_percent');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_forwarder_tokens')) {
            return;
        }

        Schema::table('pm_forwarder_tokens', function (Blueprint $table): void {
            foreach (['device_name', 'last_battery_percent', 'last_ping_at'] as $column) {
                if (Schema::hasColumn('pm_forwarder_tokens', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
