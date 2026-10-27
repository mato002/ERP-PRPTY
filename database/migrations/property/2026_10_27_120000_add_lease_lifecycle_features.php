<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_lease_rent_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('monthly_rent', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('discount_percent', 7, 3)->default(0);
            $table->decimal('escalation_percent', 7, 3)->nullable();
            $table->unsignedSmallInteger('escalation_interval_months')->nullable();
            $table->string('label', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_lease_id', 'effective_from', 'effective_to'], 'pm_lease_rent_terms_dates_idx');
        });

        Schema::create('pm_lease_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->foreignId('rent_term_id')->nullable()->constrained('pm_lease_rent_terms')->nullOnDelete();
            $table->date('effective_date');
            $table->string('amendment_type', 40);
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_lease_id', 'effective_date']);
        });

        Schema::create('pm_lease_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->foreignId('pm_tenant_id')->constrained('pm_tenants')->cascadeOnDelete();
            $table->string('role', 32)->default('tenant');
            $table->decimal('payment_share_percent', 7, 3)->default(0);
            $table->boolean('is_primary_payer')->default(false);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->unique(['pm_lease_id', 'pm_tenant_id']);
            $table->index(['pm_tenant_id', 'effective_from', 'effective_to']);
        });
        DB::table('pm_leases')->orderBy('id')->chunk(500, function ($leases): void {
            foreach ($leases as $lease) {
                DB::table('pm_lease_parties')->insertOrIgnore([
                    'pm_lease_id' => $lease->id,
                    'pm_tenant_id' => $lease->pm_tenant_id,
                    'role' => 'tenant',
                    'payment_share_percent' => 100,
                    'is_primary_payer' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        Schema::create('pm_tenant_moveout_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->foreignId('pm_tenant_id')->constrained('pm_tenants')->cascadeOnDelete();
            $table->foreignId('property_unit_id')->nullable()->constrained('property_units')->nullOnDelete();
            $table->foreignId('pm_tenant_notice_id')->nullable()->constrained('pm_tenant_notices')->nullOnDelete();
            $table->date('notice_received_on')->nullable();
            $table->date('vacate_on');
            $table->string('status', 24)->default('open');
            $table->json('checklist')->nullable();
            $table->json('final_meter_readings')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_lease_id', 'vacate_on', 'status']);
        });

        Schema::create('pm_lease_deposit_deductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_deposit_line_id')->constrained('lease_deposit_lines')->cascadeOnDelete();
            $table->foreignId('pm_lease_id')->constrained('pm_leases')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('category', 48);
            $table->string('description', 255);
            $table->date('incurred_on')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['pm_lease_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_lease_deposit_deductions');
        Schema::dropIfExists('pm_tenant_moveout_cases');
        Schema::dropIfExists('pm_lease_parties');
        Schema::dropIfExists('pm_lease_amendments');
        Schema::dropIfExists('pm_lease_rent_terms');
    }
};
