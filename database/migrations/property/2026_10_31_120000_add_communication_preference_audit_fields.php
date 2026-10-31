<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_message_preferences')) {
            return;
        }

        $addRecordedBy = ! Schema::hasColumn('pm_message_preferences', 'recorded_by_user_id');
        $addSource = ! Schema::hasColumn('pm_message_preferences', 'preference_source');
        $addRecordedAt = ! Schema::hasColumn('pm_message_preferences', 'recorded_at');
        Schema::table('pm_message_preferences', function (Blueprint $table) use ($addRecordedBy, $addSource, $addRecordedAt): void {
            if ($addRecordedBy) {
                $table->foreignId('recorded_by_user_id')->nullable()->after('digest_frequency')->constrained('users')->nullOnDelete();
            }
            if ($addSource) {
                $table->string('preference_source', 32)->nullable()->after('recorded_by_user_id');
            }
            if ($addRecordedAt) {
                $table->timestamp('recorded_at')->nullable()->after('preference_source');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_message_preferences')) {
            return;
        }

        $dropRecordedBy = Schema::hasColumn('pm_message_preferences', 'recorded_by_user_id');
        $dropColumns = array_values(array_filter(
            ['preference_source', 'recorded_at'],
            static fn (string $column): bool => Schema::hasColumn('pm_message_preferences', $column),
        ));
        Schema::table('pm_message_preferences', function (Blueprint $table) use ($dropRecordedBy, $dropColumns): void {
            if ($dropRecordedBy) {
                $table->dropConstrainedForeignId('recorded_by_user_id');
            }
            if ($dropColumns !== []) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
