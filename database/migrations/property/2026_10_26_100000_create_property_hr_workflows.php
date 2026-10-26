<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        if (! Schema::hasTable('staff_attendance')) {
            Schema::create('staff_attendance', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->date('work_date');
                $table->timestamp('clock_in_at')->nullable();
                $table->timestamp('clock_out_at')->nullable();
                $table->unsignedSmallInteger('break_minutes')->default(0);
                $table->string('status', 20)->default('present');
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['employee_id', 'work_date']);
                $table->index(['work_date', 'status']);
            });
        }

        if (! Schema::hasTable('staff_leave_entitlements')) {
            Schema::create('staff_leave_entitlements', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('leave_type', 40);
                $table->unsignedSmallInteger('year');
                $table->decimal('entitled_days', 7, 2)->default(0);
                $table->decimal('carried_days', 7, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['employee_id', 'leave_type', 'year']);
            });
        }

        if (Schema::hasTable('staff_leaves')) {
            Schema::table('staff_leaves', function (Blueprint $table): void {
                if (! Schema::hasColumn('staff_leaves', 'reviewed_by_user_id')) {
                    $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('staff_leaves', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable();
                }
            });
        }

        if (! Schema::hasTable('staff_recruitment_positions')) {
            Schema::create('staff_recruitment_positions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('agent_user_id')->index();
                $table->string('title');
                $table->string('department')->nullable();
                $table->text('description')->nullable();
                $table->string('employment_type', 30)->default('full_time');
                $table->string('status', 20)->default('open');
                $table->date('closes_on')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['agent_user_id', 'status']);
            });
        }

        if (! Schema::hasTable('staff_recruitment_applicants')) {
            Schema::create('staff_recruitment_applicants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('position_id')->constrained('staff_recruitment_positions')->cascadeOnDelete();
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->string('full_name');
                $table->string('email')->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('stage', 30)->default('applied');
                $table->text('notes')->nullable();
                $table->string('resume_path')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['position_id', 'stage']);
            });
        }

        if (! Schema::hasTable('staff_performance_reviews')) {
            Schema::create('staff_performance_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('period_start');
                $table->date('period_end');
                $table->unsignedTinyInteger('rating')->nullable();
                $table->text('strengths')->nullable();
                $table->text('improvements')->nullable();
                $table->text('goals')->nullable();
                $table->string('status', 20)->default('draft');
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'period_end']);
            });
        }

        if (! Schema::hasTable('employee_documents')) {
            Schema::create('employee_documents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('title');
                $table->string('category', 40)->default('other');
                $table->string('file_path');
                $table->string('original_name');
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('staff_training_records')) {
            Schema::create('staff_training_records', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('title');
                $table->string('provider')->nullable();
                $table->date('completed_on')->nullable();
                $table->date('expires_on')->nullable();
                $table->string('certificate_path')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'completed_on']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_leaves')) {
            Schema::table('staff_leaves', function (Blueprint $table): void {
                if (Schema::hasColumn('staff_leaves', 'reviewed_by_user_id')) {
                    $table->dropConstrainedForeignId('reviewed_by_user_id');
                }
                if (Schema::hasColumn('staff_leaves', 'reviewed_at')) {
                    $table->dropColumn('reviewed_at');
                }
            });
        }
        Schema::dropIfExists('staff_training_records');
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('staff_performance_reviews');
        Schema::dropIfExists('staff_recruitment_applicants');
        Schema::dropIfExists('staff_recruitment_positions');
        Schema::dropIfExists('staff_leave_entitlements');
        Schema::dropIfExists('staff_attendance');
    }
};
