<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_GLOBAL_INDEX = 'pm_landlord_profiles_legacy_code_unique';

    private const LEGACY_WORKSPACE_INDEX = 'pm_landlord_profiles_agent_legacy_unique';

    public function up(): void
    {
        if (! Schema::hasTable('pm_landlord_portal_profiles')) {
            return;
        }

        if (! Schema::hasColumn('pm_landlord_portal_profiles', 'agent_user_id')) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->foreignId('agent_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            });
        }

        if (Schema::hasColumn('users', 'agent_user_id')) {
            DB::table('pm_landlord_portal_profiles as profile')
                ->join('users as landlord', 'landlord.id', '=', 'profile.user_id')
                ->whereNull('profile.agent_user_id')
                ->whereNotNull('landlord.agent_user_id')
                ->select(['profile.id as profile_id', 'landlord.agent_user_id'])
                ->chunkById(200, function ($profiles): void {
                    foreach ($profiles as $profile) {
                        DB::table('pm_landlord_portal_profiles')
                            ->where('id', $profile->profile_id)
                            ->whereNull('agent_user_id')
                            ->update(['agent_user_id' => $profile->agent_user_id]);
                    }
                }, 'profile.id', 'profile_id');
        }

        if (Schema::hasIndex('pm_landlord_portal_profiles', self::LEGACY_GLOBAL_INDEX)) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_GLOBAL_INDEX);
            });
        }

        if (! Schema::hasIndex('pm_landlord_portal_profiles', self::LEGACY_WORKSPACE_INDEX)) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->unique(['agent_user_id', 'legacy_landlord_code'], self::LEGACY_WORKSPACE_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_landlord_portal_profiles')) {
            return;
        }

        if (Schema::hasIndex('pm_landlord_portal_profiles', self::LEGACY_WORKSPACE_INDEX)) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_WORKSPACE_INDEX);
            });
        }

        $hasDuplicateCodes = DB::table('pm_landlord_portal_profiles')
            ->whereNotNull('legacy_landlord_code')
            ->where('legacy_landlord_code', '<>', '')
            ->select('legacy_landlord_code')
            ->groupBy('legacy_landlord_code')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $hasDuplicateCodes && ! Schema::hasIndex('pm_landlord_portal_profiles', self::LEGACY_GLOBAL_INDEX)) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->unique('legacy_landlord_code', self::LEGACY_GLOBAL_INDEX);
            });
        }

        if (Schema::hasColumn('pm_landlord_portal_profiles', 'agent_user_id')) {
            Schema::table('pm_landlord_portal_profiles', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('agent_user_id');
            });
        }
    }
};
