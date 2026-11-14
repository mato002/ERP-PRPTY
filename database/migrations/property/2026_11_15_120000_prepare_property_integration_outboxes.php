<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_bank_api_connections')) {
            Schema::create('pm_bank_api_connections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('provider', 48);
                $table->string('environment', 16)->default('sandbox');
                $table->string('status', 24)->default('draft');
                $table->longText('connection_config')->nullable();
                $table->timestamp('last_tested_at')->nullable();
                $table->text('last_test_message')->nullable();
                $table->timestamps();
                $table->unique(['agent_user_id', 'provider'], 'pm_bank_api_agent_provider_unique');
                $table->index(['provider', 'status'], 'pm_bank_api_provider_status_idx');
            });
        }

        if (! Schema::hasTable('pm_etims_connections')) {
            Schema::create('pm_etims_connections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('kra_pin', 32);
                $table->string('branch_id', 32)->nullable();
                $table->string('device_serial', 96)->nullable();
                $table->string('environment', 16)->default('sandbox');
                $table->string('provider', 48)->default('disabled');
                $table->string('status', 32)->default('not_configured');
                $table->longText('credentials')->nullable();
                $table->json('tax_code_map')->nullable();
                $table->json('item_code_map')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('last_tested_at')->nullable();
                $table->text('last_test_message')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pm_etims_submissions')) {
            Schema::create('pm_etims_submissions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('agent_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('pm_invoice_id')->constrained('pm_invoices')->cascadeOnDelete();
                $table->string('document_key', 191);
                $table->string('provider', 48);
                $table->string('environment', 16);
                $table->string('status', 24)->default('queued');
                $table->string('idempotency_key', 96)->unique();
                $table->longText('document_payload');
                $table->longText('response_payload')->nullable();
                $table->string('control_number', 120)->nullable();
                $table->string('receipt_number', 120)->nullable();
                $table->text('receipt_signature')->nullable();
                $table->text('qr_code')->nullable();
                $table->string('error_code', 80)->nullable();
                $table->text('last_error')->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
                $table->unique(['agent_user_id', 'document_key'], 'pm_etims_agent_doc_unique');
                $table->index(['agent_user_id', 'status', 'created_at'], 'pm_etims_agent_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_etims_submissions');
        Schema::dropIfExists('pm_etims_connections');
        Schema::dropIfExists('pm_bank_api_connections');
    }
};
