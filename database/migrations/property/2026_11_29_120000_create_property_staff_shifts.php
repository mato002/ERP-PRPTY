<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounting_payroll_lines') && ! Schema::hasColumn('accounting_payroll_lines', 'property_id')) {
            Schema::table('accounting_payroll_lines', function (Blueprint $table): void {
                $table->foreignId('property_id')->nullable()->after('employee_id')->constrained('properties')->nullOnDelete();
            });
        }
        if (! Schema::hasTable('staff_shifts')) {
            Schema::create('staff_shifts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('relief_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->date('shift_date');
                $table->time('starts_at');
                $table->time('ends_at');
                $table->unsignedSmallInteger('break_minutes')->default(0);
                $table->string('status', 24)->default('scheduled');
                $table->string('notes', 1000)->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['property_id', 'shift_date', 'status']);
                $table->index(['employee_id', 'shift_date']);
            });
        }

        if (Schema::hasTable('staff_attendance') && ! Schema::hasColumn('staff_attendance', 'shift_id')) {
            Schema::table('staff_attendance', function (Blueprint $table): void {
                $table->foreignId('shift_id')->nullable()->after('property_id')->constrained('staff_shifts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('accounting_payroll_lines') && Schema::hasColumn('accounting_payroll_lines', 'property_id')) {
            Schema::table('accounting_payroll_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('property_id'));
        }
        if (Schema::hasTable('staff_attendance') && Schema::hasColumn('staff_attendance', 'shift_id')) {
            Schema::table('staff_attendance', fn (Blueprint $table) => $table->dropConstrainedForeignId('shift_id'));
        }
        Schema::dropIfExists('staff_shifts');
    }
};
