<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_invoice_groups')) {
            Schema::create('pm_invoice_groups', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pm_tenant_id')->constrained('pm_tenants')->cascadeOnDelete();
                $table->foreignId('agent_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('group_no', 48)->unique();
                $table->string('billing_period', 7)->nullable();
                $table->date('issue_date');
                $table->date('due_date')->nullable();
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->string('share_token', 64)->nullable()->unique();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['pm_tenant_id', 'billing_period']);
                $table->index(['agent_user_id', 'created_at']);
            });
        }

        if (Schema::hasTable('pm_invoices') && ! Schema::hasColumn('pm_invoices', 'pm_invoice_group_id')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                $table->foreignId('pm_invoice_group_id')->nullable()->after('original_invoice_id')
                    ->constrained('pm_invoice_groups')->nullOnDelete();
                $table->index('pm_invoice_group_id', 'pm_invoices_group_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_invoices') && Schema::hasColumn('pm_invoices', 'pm_invoice_group_id')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                $table->dropForeign(['pm_invoice_group_id']);
                $table->dropIndex('pm_invoices_group_idx');
                $table->dropColumn('pm_invoice_group_id');
            });
        }
        Schema::dropIfExists('pm_invoice_groups');
    }
};
