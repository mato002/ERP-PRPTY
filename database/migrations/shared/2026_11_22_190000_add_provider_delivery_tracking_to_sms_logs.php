<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('sms_logs', 'provider')) {
                $table->string('provider', 40)->nullable()->after('status');
            }
            if (! Schema::hasColumn('sms_logs', 'provider_message_id')) {
                $table->string('provider_message_id', 191)->nullable()->after('provider');
            }
            if (! Schema::hasColumn('sms_logs', 'delivery_status')) {
                $table->string('delivery_status', 24)->nullable()->after('provider_message_id');
            }
            if (! Schema::hasColumn('sms_logs', 'delivered_at')) {
                $table->timestamp('delivered_at')->nullable()->after('sent_at');
            }
            if (! Schema::hasColumn('sms_logs', 'provider_message_id')) {
                // Column is added above; index creation is deliberately deferred below.
            }
        });
        if (Schema::hasColumn('sms_logs', 'provider') && Schema::hasColumn('sms_logs', 'provider_message_id')) {
            Schema::table('sms_logs', fn (Blueprint $table) => $table->index(['provider', 'provider_message_id'], 'sms_logs_provider_message_idx'));
        }
    }

    public function down(): void
    {
        Schema::table('sms_logs', function (Blueprint $table): void {
            if (Schema::hasColumn('sms_logs', 'delivered_at')) $table->dropColumn('delivered_at');
            if (Schema::hasColumn('sms_logs', 'delivery_status')) $table->dropColumn('delivery_status');
            if (Schema::hasColumn('sms_logs', 'provider_message_id')) $table->dropColumn('provider_message_id');
            if (Schema::hasColumn('sms_logs', 'provider')) {
                $table->dropIndex('sms_logs_provider_message_idx');
                $table->dropColumn('provider');
            }
        });
    }
};
