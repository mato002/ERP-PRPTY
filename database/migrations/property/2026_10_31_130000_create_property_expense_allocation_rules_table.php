<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('property_expense_allocation_rules')) {
            return;
        }

        Schema::create('property_expense_allocation_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->foreignId('expense_account_id')->constrained('accounting_chart_accounts')->restrictOnDelete();
            $table->foreignId('offset_account_id')->constrained('accounting_chart_accounts')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('basis', 20)->default('equal');
            $table->json('property_ids');
            $table->date('next_run_on');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
            $table->index(['agent_user_id', 'is_active', 'next_run_on'], 'property_expense_rules_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_expense_allocation_rules');
    }
};
