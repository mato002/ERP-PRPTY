<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_attendance') && ! Schema::hasColumn('staff_attendance', 'property_id')) {
            Schema::table('staff_attendance', function (Blueprint $table): void {
                $table->foreignId('property_id')->nullable()->after('employee_id')->constrained('properties')->nullOnDelete();
            });
        }

        if (Schema::hasTable('staff_leaves')) {
            Schema::table('staff_leaves', function (Blueprint $table): void {
                if (! Schema::hasColumn('staff_leaves', 'cover_employee_id')) {
                    $table->foreignId('cover_employee_id')->nullable()->after('employee_id')->constrained('employees')->nullOnDelete();
                }
                if (! Schema::hasColumn('staff_leaves', 'attachment_path')) {
                    $table->string('attachment_path', 500)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_leaves')) {
            Schema::table('staff_leaves', function (Blueprint $table): void {
                if (Schema::hasColumn('staff_leaves', 'cover_employee_id')) $table->dropConstrainedForeignId('cover_employee_id');
                if (Schema::hasColumn('staff_leaves', 'attachment_path')) $table->dropColumn('attachment_path');
            });
        }
        if (Schema::hasTable('staff_attendance') && Schema::hasColumn('staff_attendance', 'property_id')) {
            Schema::table('staff_attendance', fn (Blueprint $table) => $table->dropConstrainedForeignId('property_id'));
        }
    }
};
