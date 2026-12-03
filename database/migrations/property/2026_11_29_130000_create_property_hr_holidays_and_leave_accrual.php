<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_holidays')) {
            Schema::create('staff_holidays', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                MigrationForeignKey::constrain($table, 'agent_user_id', 'users', 'staff_holidays_owner_fk');
                $table->date('holiday_date');
                $table->string('name', 160);
                $table->string('holiday_type', 24)->default('public');
                $table->string('county', 100)->nullable();
                $table->boolean('is_enabled')->default(true);
                MigrationForeignKey::idColumn($table, 'created_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'created_by_user_id', 'users', 'staff_holidays_creator_fk', 'set null');
                $table->timestamps();
                $table->index(['agent_user_id', 'holiday_date', 'is_enabled']);
                $table->unique(['agent_user_id', 'holiday_date', 'name']);
            });
        }

        if (Schema::hasTable('staff_leave_entitlements') && ! Schema::hasColumn('staff_leave_entitlements', 'accrual_method')) {
            Schema::table('staff_leave_entitlements', function (Blueprint $table): void {
                $table->string('accrual_method', 20)->default('upfront');
                $table->date('accrual_start_date')->nullable();
            });
        }

    }

    public function down(): void
    {
        if (Schema::hasTable('staff_leave_entitlements')) {
            Schema::table('staff_leave_entitlements', function (Blueprint $table): void {
                if (Schema::hasColumn('staff_leave_entitlements', 'accrual_method')) $table->dropColumn('accrual_method');
                if (Schema::hasColumn('staff_leave_entitlements', 'accrual_start_date')) $table->dropColumn('accrual_start_date');
            });
        }
        Schema::dropIfExists('staff_holidays');
    }
};
