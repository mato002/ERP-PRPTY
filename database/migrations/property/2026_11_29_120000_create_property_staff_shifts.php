<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounting_payroll_lines') && ! Schema::hasColumn('accounting_payroll_lines', 'property_id')) {
            Schema::table('accounting_payroll_lines', function (Blueprint $table): void {
                MigrationForeignKey::idColumn($table, 'property_id', 'properties', nullable: true, after: 'employee_id');
                MigrationForeignKey::constrain($table, 'property_id', 'properties', 'acct_payroll_property_fk', 'set null');
            });
        }
        // The employee module is optional in some deployments. Do not create
        // a table with a broken FK when its parent table is not installed.
        if (Schema::hasTable('employees') && ! Schema::hasTable('staff_shifts')) {
            Schema::create('staff_shifts', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_shift_employee_fk');
                MigrationForeignKey::idColumn($table, 'property_id', 'properties');
                MigrationForeignKey::constrain($table, 'property_id', 'properties', 'staff_shift_property_fk');
                MigrationForeignKey::idColumn($table, 'relief_employee_id', 'employees', nullable: true);
                MigrationForeignKey::constrain($table, 'relief_employee_id', 'employees', 'staff_shift_relief_fk', 'set null');
                $table->date('shift_date');
                $table->time('starts_at');
                $table->time('ends_at');
                $table->unsignedSmallInteger('break_minutes')->default(0);
                $table->string('status', 24)->default('scheduled');
                $table->string('notes', 1000)->nullable();
                MigrationForeignKey::idColumn($table, 'created_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'created_by_user_id', 'users', 'staff_shift_creator_fk', 'set null');
                $table->timestamps();
                $table->index(['property_id', 'shift_date', 'status']);
                $table->index(['employee_id', 'shift_date']);
            });
        }

        if (Schema::hasTable('staff_shifts') && Schema::hasTable('staff_attendance') && ! Schema::hasColumn('staff_attendance', 'shift_id')) {
            Schema::table('staff_attendance', function (Blueprint $table): void {
                MigrationForeignKey::idColumn($table, 'shift_id', 'staff_shifts', nullable: true, after: 'property_id');
                MigrationForeignKey::constrain($table, 'shift_id', 'staff_shifts', 'staff_attendance_shift_fk', 'set null');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('accounting_payroll_lines') && Schema::hasColumn('accounting_payroll_lines', 'property_id')) {
            Schema::table('accounting_payroll_lines', function (Blueprint $table): void {
                $table->dropForeign('acct_payroll_property_fk');
                $table->dropColumn('property_id');
            });
        }
        if (Schema::hasTable('staff_attendance') && Schema::hasColumn('staff_attendance', 'shift_id')) {
            Schema::table('staff_attendance', function (Blueprint $table): void {
                $table->dropForeign('staff_attendance_shift_fk');
                $table->dropColumn('shift_id');
            });
        }
        Schema::dropIfExists('staff_shifts');
    }
};
