<?php

use App\Support\MigrationForeignKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_leaves')) {
            return;
        }

        Schema::create('staff_leaves', function (Blueprint $table): void {
            $table->id();
            MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
            MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_leaves_employee_fk');
            MigrationForeignKey::idColumn($table, 'cover_employee_id', 'employees', nullable: true);
            MigrationForeignKey::constrain($table, 'cover_employee_id', 'employees', 'staff_leaves_cover_fk', 'set null');
            $table->string('leave_type', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');
            $table->string('status', 20)->default('pending');
            $table->json('form_meta')->nullable();
            $table->text('notes')->nullable();
            MigrationForeignKey::idColumn($table, 'reviewed_by_user_id', 'users', nullable: true);
            MigrationForeignKey::constrain($table, 'reviewed_by_user_id', 'users', 'staff_leaves_reviewer_fk', 'set null');
            $table->timestamp('reviewed_at')->nullable();
            $table->string('attachment_path')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status', 'start_date'], 'staff_leaves_employee_status_start_idx');
            $table->index(['start_date', 'end_date', 'status'], 'staff_leaves_dates_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_leaves');
    }
};
