<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) return;

        $hasPayrollLines = Schema::hasTable('accounting_payroll_lines');

        if (! Schema::hasTable('staff_expense_claims')) {
            Schema::create('staff_expense_claims', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_claim_employee_fk');
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                $table->index('agent_user_id');
                MigrationForeignKey::idColumn($table, 'property_id', 'properties', nullable: true);
                MigrationForeignKey::constrain($table, 'property_id', 'properties', 'staff_claim_property_fk', 'set null');
                $table->string('claim_number', 40)->unique();
                $table->string('category', 80);
                $table->string('title', 191);
                $table->text('description')->nullable();
                $table->date('expense_date');
                $table->decimal('amount', 14, 2);
                $table->string('currency', 8)->default('KES');
                $table->string('receipt_path')->nullable();
                $table->string('receipt_name')->nullable();
                $table->string('status', 24)->default('submitted');
                MigrationForeignKey::idColumn($table, 'reviewed_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'reviewed_by_user_id', 'users', 'staff_claim_reviewer_fk', 'set null');
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                MigrationForeignKey::idColumn($table, 'paid_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'paid_by_user_id', 'users', 'staff_claim_payer_fk', 'set null');
                $table->date('paid_at')->nullable();
                $table->string('payment_reference', 120)->nullable();
                $table->timestamps();
                $table->index(['agent_user_id', 'status', 'expense_date'], 'staff_claim_owner_status_date_idx');
            });
        }

        if (! Schema::hasTable('staff_onboarding_tasks')) {
            Schema::create('staff_onboarding_tasks', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_onboard_employee_fk');
                $table->string('title', 191);
                $table->text('instructions')->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 20)->default('pending');
                MigrationForeignKey::idColumn($table, 'completed_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'completed_by_user_id', 'users', 'staff_onboard_completer_fk', 'set null');
                $table->timestamp('completed_at')->nullable();
                MigrationForeignKey::idColumn($table, 'created_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'created_by_user_id', 'users', 'staff_onboard_creator_fk', 'set null');
                $table->timestamps();
                $table->index(['employee_id', 'status', 'due_date'], 'staff_onboard_tasks_emp_status_due_idx');
            });
        }

        if (! Schema::hasTable('employee_pay_components')) {
            Schema::create('employee_pay_components', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'employee_pay_employee_fk');
                MigrationForeignKey::idColumn($table, 'property_id', 'properties', nullable: true);
                MigrationForeignKey::constrain($table, 'property_id', 'properties', 'employee_pay_property_fk', 'set null');
                $table->string('label', 120);
                $table->string('component_type', 24)->default('allowance');
                $table->string('frequency', 20)->default('monthly');
                $table->decimal('amount', 14, 2);
                $table->boolean('taxable')->default(true);
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                MigrationForeignKey::idColumn($table, 'created_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'created_by_user_id', 'users', 'employee_pay_creator_fk', 'set null');
                $table->timestamps();
                $table->index(['employee_id', 'is_active', 'effective_from'], 'employee_pay_components_effective_idx');
            });
        }

        if (! Schema::hasTable('employee_compensation_history')) {
            Schema::create('employee_compensation_history', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'employee_comp_employee_fk');
                MigrationForeignKey::idColumn($table, 'changed_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'changed_by_user_id', 'users', 'employee_comp_actor_fk', 'set null');
                $table->date('effective_from');
                $table->string('pay_basis', 30)->nullable();
                $table->decimal('pay_rate', 14, 2)->nullable();
                $table->string('pay_frequency', 30)->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();
                $table->index(['employee_id', 'effective_from'], 'employee_comp_history_effective_idx');
            });
        }

        if (! Schema::hasTable('staff_hr_audit_events')) {
            Schema::create('staff_hr_audit_events', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees', nullable: true);
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_hr_audit_employee_fk', 'set null');
                MigrationForeignKey::idColumn($table, 'actor_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'actor_user_id', 'users', 'staff_hr_audit_actor_fk', 'set null');
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                $table->index('agent_user_id');
                $table->string('event_type', 80);
                $table->string('subject_type', 80)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->json('details')->nullable();
                $table->timestamps();
                $table->index(['agent_user_id', 'created_at'], 'staff_hr_audit_owner_created_idx');
            });
        }

        if (! Schema::hasTable('staff_final_settlements')) {
            Schema::create('staff_final_settlements', function (Blueprint $table) use ($hasPayrollLines): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'employee_id', 'employees');
                MigrationForeignKey::constrain($table, 'employee_id', 'employees', 'staff_final_employee_fk');
                MigrationForeignKey::idColumn($table, 'agent_user_id', 'users');
                $table->index('agent_user_id');
                $table->date('exit_date');
                $table->decimal('salary_due', 14, 2)->default(0);
                $table->decimal('leave_encashment', 14, 2)->default(0);
                $table->decimal('notice_pay', 14, 2)->default(0);
                $table->decimal('other_pay', 14, 2)->default(0);
                $table->decimal('recoveries', 14, 2)->default(0);
                $table->string('status', 24)->default('draft');
                MigrationForeignKey::idColumn($table, 'created_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'created_by_user_id', 'users', 'staff_final_creator_fk', 'set null');
                MigrationForeignKey::idColumn($table, 'approved_by_user_id', 'users', nullable: true);
                MigrationForeignKey::constrain($table, 'approved_by_user_id', 'users', 'staff_final_approver_fk', 'set null');
                $table->timestamp('approved_at')->nullable();
                MigrationForeignKey::idColumn($table, 'accounting_payroll_line_id', 'accounting_payroll_lines', nullable: true);
                if ($hasPayrollLines) {
                    MigrationForeignKey::constrain($table, 'accounting_payroll_line_id', 'accounting_payroll_lines', 'staff_final_payroll_line_fk', 'set null');
                }
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['employee_id','status','exit_date'], 'staff_final_settlement_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_hr_audit_events');
        Schema::dropIfExists('staff_final_settlements');
        Schema::dropIfExists('employee_compensation_history');
        Schema::dropIfExists('employee_pay_components');
        Schema::dropIfExists('staff_onboarding_tasks');
        Schema::dropIfExists('staff_expense_claims');
    }
};
