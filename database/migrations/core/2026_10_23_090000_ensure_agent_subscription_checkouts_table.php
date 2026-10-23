<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agent_subscription_checkouts')) {
            return;
        }

        Schema::create('agent_subscription_checkouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_package_id')->constrained()->restrictOnDelete();
            $table->string('billing_term', 16);
            $table->string('payment_method', 24)->default('paystack');
            $table->decimal('amount', 10, 2);
            $table->unsignedInteger('units_count');
            $table->string('phone', 20)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('checkout_request_id')->nullable()->unique();
            $table->string('paystack_reference')->nullable()->unique();
            $table->string('merchant_request_id')->nullable();
            $table->string('mpesa_receipt')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        // This repair migration must not drop a table that may contain live checkouts.
    }
};
