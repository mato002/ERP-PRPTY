<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_landlord_commission_invoices')) {
            Schema::create('pm_landlord_commission_invoices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('landlord_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
                $table->foreignId('payout_item_id')->constrained('pm_landlord_payout_items')->cascadeOnDelete();
                $table->char('period_month', 7);
                $table->string('invoice_no', 80)->unique();
                $table->date('issue_date');
                $table->decimal('commission_amount', 14, 2);
                $table->decimal('vat_rate', 8, 4)->default(0);
                $table->decimal('vat_amount', 14, 2)->default(0);
                $table->decimal('total_amount', 14, 2);
                $table->string('currency', 3)->default('KES');
                $table->string('status', 24)->default('issued');
                $table->text('etims_error')->nullable();
                $table->timestamps();
                $table->unique('payout_item_id', 'pm_landlord_commission_invoice_payout_uq');
                $table->index(['agent_user_id', 'period_month']);
            });
        }

        if (Schema::hasTable('pm_etims_submissions') && Schema::hasColumn('pm_etims_submissions', 'pm_invoice_id')
            && ! Schema::hasColumn('pm_etims_submissions', 'commission_invoice_id')) {
            Schema::table('pm_etims_submissions', function (Blueprint $table): void {
                $table->foreignId('commission_invoice_id')->nullable()->after('pm_invoice_id')
                    ->constrained('pm_landlord_commission_invoices')->nullOnDelete();
                $table->unsignedBigInteger('pm_invoice_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_etims_submissions') && Schema::hasColumn('pm_etims_submissions', 'commission_invoice_id')) {
            Schema::table('pm_etims_submissions', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('commission_invoice_id');
            });
        }
        Schema::dropIfExists('pm_landlord_commission_invoices');
    }
};
