<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_property_service_charge_budgets')) {
            Schema::create('pm_property_service_charge_budgets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedSmallInteger('fiscal_year');
                $table->string('category', 100);
                $table->decimal('budget_amount', 14, 2);
                $table->string('notes', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['property_id', 'fiscal_year', 'category'], 'pm_service_budget_property_year_category_uq');
                $table->index(['agent_user_id', 'fiscal_year'], 'pm_svc_budget_agent_year_idx');
            });
        }

        // A prior interrupted migration may have created this table before
        // adding its indexes. Repair that state on retry as well.
        if (Schema::hasTable('pm_property_service_charge_budgets') && ! collect(Schema::getIndexes('pm_property_service_charge_budgets'))->contains(fn (array $index): bool => ($index['name'] ?? '') === 'pm_svc_budget_agent_year_idx')) {
            Schema::table('pm_property_service_charge_budgets', function (Blueprint $table): void {
                $table->index(['agent_user_id', 'fiscal_year'], 'pm_svc_budget_agent_year_idx');
            });
        }

        if (! Schema::hasTable('pm_property_reserve_transactions')) {
            Schema::create('pm_property_reserve_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('transacted_at');
                $table->string('transaction_type', 20);
                $table->decimal('amount', 14, 2);
                $table->string('reference', 191)->nullable();
                $table->string('description', 500)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['property_id', 'transacted_at'], 'pm_svc_reserve_property_date_idx');
                $table->index(['agent_user_id', 'transacted_at'], 'pm_svc_reserve_agent_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_property_reserve_transactions');
        Schema::dropIfExists('pm_property_service_charge_budgets');
    }
};
