<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_tenant_collection_contacts')) {
            return;
        }

        Schema::create('pm_tenant_collection_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_tenant_id')->constrained('pm_tenants')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_method', 24)->default('call');
            $table->string('outcome', 32);
            $table->dateTime('contacted_at');
            $table->date('promised_payment_date')->nullable();
            $table->text('notes');
            $table->timestamps();

            $table->index(['pm_tenant_id', 'contacted_at'], 'tenant_collection_contact_recent_idx');
            $table->index(['pm_tenant_id', 'promised_payment_date'], 'tenant_collection_promise_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_tenant_collection_contacts');
    }
};
