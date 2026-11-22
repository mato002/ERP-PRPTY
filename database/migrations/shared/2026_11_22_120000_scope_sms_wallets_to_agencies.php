<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sms_wallets', 'agent_user_id')) {
            Schema::table('sms_wallets', function (Blueprint $table): void {
                $table->foreignId('agent_user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
                $table->unique('agent_user_id', 'sms_wallets_agency_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sms_wallets', 'agent_user_id')) {
            Schema::table('sms_wallets', function (Blueprint $table): void {
                $table->dropUnique('sms_wallets_agency_unique');
                $table->dropConstrainedForeignId('agent_user_id');
            });
        }
    }
};
